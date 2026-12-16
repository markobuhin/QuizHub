<?php
declare(strict_types=1);

namespace App\Services;

use JsonException;

final class OpenTriviaClient
{
    private const CATEGORY_TTL = 86400;
    private const MIN_SECONDS_BETWEEN_CALLS = 5;

    private string $baseUrl;
    private int $timeout;
    private string $mock;
    private string $cacheFile;

    public function __construct()
    {
        $this->baseUrl = rtrim((string) config('trivia.base_url', 'https://opentdb.com'), '/');
        $this->timeout = (int) config('trivia.timeout', 8);
        $this->mock = (string) config('trivia.mock', '');
        $this->cacheFile = ROOT_PATH . '/storage/cache/opentdb_categories.json';
    }

    public function isMock(): bool
    {
        return $this->mock !== '';
    }

    public function categories(): array
    {
        $cached = $this->readCache();
        if ($cached !== null && time() - $cached['fetched_at'] < self::CATEGORY_TTL) {
            return $cached + ['stale' => false];
        }

        try {
            $json = $this->request('/api_category.php');
            $items = [];
            foreach (is_array($json['trivia_categories'] ?? null) ? $json['trivia_categories'] : [] as $c) {
                if (is_array($c) && is_int($c['id'] ?? null) && is_string($c['name'] ?? null)) {
                    $items[] = ['id' => $c['id'], 'name' => $c['name']];
                }
            }
            if ($items === []) {
                throw new ExternalServiceException('Servis je vratio odgovor neočekivane strukture (nema popisa kategorija).');
            }
            $data = ['items' => $items, 'fetched_at' => time()];
            $this->writeCache($data);
            return $data + ['stale' => false];
        } catch (ExternalServiceException $e) {
            if ($cached !== null) {
                return $cached + ['stale' => true];
            }
            throw $e;
        }
    }

    public function questions(int $amount, ?int $category, ?string $difficulty): array
    {
        $query = ['amount' => $amount, 'encode' => 'url3986'];
        if ($category !== null) {
            $query['category'] = $category;
        }
        if ($difficulty !== null) {
            $query['difficulty'] = $difficulty;
        }

        $this->throttle();
        $json = $this->request('/api.php?' . http_build_query($query));

        if (!is_int($json['response_code'] ?? null) || !is_array($json['results'] ?? null)) {
            throw new ExternalServiceException('Servis je vratio odgovor neočekivane strukture.');
        }
        switch ($json['response_code']) {
            case 0:
                break;
            case 1:
                throw new ExternalServiceException('Servis nema dovoljno pitanja za odabrane postavke. Smanjite broj pitanja ili promijenite kategoriju/težinu.');
            case 5:
                throw new ExternalServiceException('Previše zahtjeva prema servisu. Pričekajte nekoliko sekundi i pokušajte ponovno.');
            default:
                throw new ExternalServiceException('Servis je odbio zahtjev (kod ' . $json['response_code'] . ').');
        }

        $out = [];
        foreach ($json['results'] as $item) {
            $q = $this->mapQuestion($item);
            if ($q !== null) {
                $out[] = $q;
            }
        }
        if ($out === []) {
            throw new ExternalServiceException('Servis je vratio pitanja bez potrebnih polja.');
        }
        return $out;
    }

    private function mapQuestion(mixed $item): ?array
    {
        if (!is_array($item)
            || !in_array($item['type'] ?? null, ['multiple', 'boolean'], true)
            || !is_string($item['question'] ?? null)
            || !is_string($item['correct_answer'] ?? null)
            || !is_array($item['incorrect_answers'] ?? null)) {
            return null;
        }
        $text = trim(rawurldecode($item['question']));
        $correct = trim(rawurldecode($item['correct_answer']));
        $wrong = [];
        foreach ($item['incorrect_answers'] as $w) {
            if (is_string($w) && trim(rawurldecode($w)) !== '') {
                $wrong[] = trim(rawurldecode($w));
            }
        }
        if ($text === '' || $correct === '' || $wrong === [] || mb_strlen($text) > 1000) {
            return null;
        }

        if ($item['type'] === 'boolean') {
            $isTrue = strcasecmp($correct, 'True') === 0;
            $answers = [['text' => 'Točno', 'correct' => $isTrue], ['text' => 'Netočno', 'correct' => !$isTrue]];
        } else {
            $answers = [['text' => mb_substr($correct, 0, 500), 'correct' => true]];
            foreach ($wrong as $w) {
                $answers[] = ['text' => mb_substr($w, 0, 500), 'correct' => false];
            }
            shuffle($answers);
        }
        return [
            'text'       => $text,
            'difficulty' => is_string($item['difficulty'] ?? null) ? rawurldecode($item['difficulty']) : '',
            'answers'    => $answers,
        ];
    }

    private function request(string $path): array
    {
        if ($this->mock !== '') {
            return $this->mockResponse($path);
        }

        $ch = curl_init($this->baseUrl . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(5, $this->timeout),
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
            CURLOPT_USERAGENT      => 'QuizHub/1.0 (studentski projekt)',
        ]);
        $body = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($errno === CURLE_OPERATION_TIMEDOUT) {
            $this->log("timeout: $path");
            throw new ExternalServiceException('Vanjski servis ne odgovara (isteklo je vrijeme čekanja). Pokušajte kasnije.');
        }
        if ($errno !== 0 || $body === false) {
            $this->log("curl $errno $error: $path");
            throw new ExternalServiceException('Vanjski servis trenutno nije dostupan. Pokušajte kasnije.');
        }
        if ($status === 429) {
            throw new ExternalServiceException('Previše zahtjeva prema servisu. Pričekajte nekoliko sekundi i pokušajte ponovno.');
        }
        if ($status < 200 || $status >= 300) {
            $this->log("HTTP $status: $path");
            throw new ExternalServiceException("Vanjski servis je vratio pogrešku (HTTP $status).");
        }
        return $this->decode((string) $body);
    }

    private function decode(string $body): array
    {
        try {
            $json = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ExternalServiceException('Vanjski servis je vratio neispravan JSON.');
        }
        if (!is_array($json)) {
            throw new ExternalServiceException('Servis je vratio odgovor neočekivane strukture.');
        }
        return $json;
    }

    private function mockResponse(string $path): array
    {
        return match ($this->mock) {
            'timeout' => throw new ExternalServiceException('[TEST] Vanjski servis ne odgovara (isteklo je vrijeme čekanja). Pokušajte kasnije.'),
            'error'   => throw new ExternalServiceException('[TEST] Vanjski servis je vratio pogrešku (HTTP 503).'),
            'invalid' => $this->decode('{"status":"ok","items":[{"pitanje":"bez ocekivanih polja"}]}'),
            default   => throw new ExternalServiceException('[TEST] Nepoznata vrijednost TRIVIA_MOCK.'),
        };
    }

    private function throttle(): void
    {
        $last = (int) ($_SESSION['_trivia_last_call'] ?? 0);
        $wait = self::MIN_SECONDS_BETWEEN_CALLS - (time() - $last);
        if ($wait > 0) {
            throw new ExternalServiceException("Pričekajte još $wait s prije novog dohvaćanja (ograničenje servisa).");
        }
        $_SESSION['_trivia_last_call'] = time();
    }

    private function readCache(): ?array
    {
        if (!is_file($this->cacheFile)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($this->cacheFile), true);
        if (!is_array($data) || !is_array($data['items'] ?? null) || !is_int($data['fetched_at'] ?? null)) {
            return null;
        }
        return ['items' => $data['items'], 'fetched_at' => $data['fetched_at']];
    }

    private function writeCache(array $data): void
    {
        $dir = dirname($this->cacheFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($this->cacheFile, json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    private function log(string $message): void
    {
        error_log(sprintf("[%s] OpenTrivia %s\n", date('c'), $message), 3, ROOT_PATH . '/storage/logs/app.log');
    }
}
