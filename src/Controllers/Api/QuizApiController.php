<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\ApiResponse;
use App\Core\HtmlSanitizer;
use App\Core\ImageUpload;
use App\Models\Attempt;
use App\Models\Category;
use App\Models\Question;
use App\Models\Quiz;

/**
 * /api/v1/kvizovi
 * Javno: samo objavljeni kvizovi. Izmjene: kreator (svoji kvizovi) i administrator (svi).
 */
final class QuizApiController extends ApiController
{
    /** GET /api/v1/kvizovi?page=1&per_page=10&kategorija=2&q=rim */
    public function index(): void
    {
        $perPage = $this->queryInt('per_page', 10, 1, 50);
        $page = $this->queryInt('page', 1, 1, 100000);
        $categoryId = isset($_GET['kategorija']) && $_GET['kategorija'] !== ''
            ? $this->queryInt('kategorija', 0, 1, PHP_INT_MAX) : null;
        $search = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 100) : '';
        $sort = $_GET['sort'] ?? 'najnoviji';
        if (!is_string($sort) || !array_key_exists($sort, Quiz::SORTS)) {
            ApiResponse::error(400, 'Neispravan parametar sortiranja.',
                ['sort' => 'Dopuštene vrijednosti: ' . implode(', ', array_keys(Quiz::SORTS)) . '.']);
        }

        // Kvizovi "samo za prijatelje" vide se samo s tokenom autora, njegova prijatelja ili administratora.
        $viewer = $this->optionalUser();
        $total = Quiz::countPublished($search, $categoryId, $viewer);
        $pages = max(1, (int) ceil($total / $perPage));
        $items = Quiz::searchPublished($search, $categoryId, $perPage, ($page - 1) * $perPage, $sort, [], $viewer);

        ApiResponse::ok(array_map([$this, 'card'], $items), 200, [
            'page' => $page, 'per_page' => $perPage, 'total' => $total, 'pages' => $pages, 'sort' => $sort,
        ]);
    }

    /** GET /api/v1/kvizovi/{id} — neobjavljeni kviz vidi samo autor/administrator s tokenom. */
    public function show(string $id): void
    {
        $quiz = $this->visibleQuiz($id);
        ApiResponse::ok($this->detail($quiz));
    }

    /** GET /api/v1/kvizovi/{id}/rang-lista */
    public function leaderboard(string $id): void
    {
        $quiz = $this->visibleQuiz($id);
        $rows = [];
        foreach (Attempt::leaderboard((int) $quiz['id']) as $i => $r) {
            $rows[] = [
                'rank'               => $i + 1,
                'username'           => $r['username'],
                'score'              => (int) $r['score'],
                'total'              => (int) $r['total'],
                'accuracy'           => (float) $r['accuracy'],
                'time_taken_seconds' => $r['time_taken_seconds'] !== null ? (int) $r['time_taken_seconds'] : null,
            ];
        }
        ApiResponse::ok($rows);
    }

    /** POST /api/v1/kvizovi — novi kviz (uvijek nacrt). */
    public function store(): void
    {
        $user = $this->requireUser('creator', 'admin');
        $in = $this->jsonBody('quiz-create.schema.json');
        $this->assertCategory($in['category_id']);

        $id = Quiz::create((int) $user['id'], [
            'category_id'        => $in['category_id'],
            'title'              => trim($in['title']),
            'summary'            => trim($in['summary']),
            'content'            => $this->cleanContent($in['content'] ?? null),
            'keywords'           => $this->nullIfEmpty($in['keywords'] ?? null),
            'image_path'         => null,
            'available_from'     => null,
            'available_until'    => null,
            'time_limit_seconds' => $in['time_limit_seconds'] ?? null,
        ]);
        ApiResponse::ok($this->detail(Quiz::findDetail($id)), 201, null, ['Location' => url('/api/v1/kvizovi/' . $id)]);
    }

    /** PATCH /api/v1/kvizovi/{id} — djelomična izmjena, uključujući status. */
    public function update(string $id): void
    {
        $quiz = $this->ownedQuiz($id);
        $in = $this->jsonBody('quiz-update.schema.json');

        if (isset($in['category_id'])) {
            $this->assertCategory($in['category_id']);
        }
        if (($in['status'] ?? null) === 'published' && $quiz['status'] !== 'published') {
            $counts = Question::counts((int) $quiz['id']);
            if ($counts['total'] < 1 || $counts['approved'] < $counts['total']) {
                ApiResponse::error(400, 'Kviz se može objaviti tek kad ima pitanja i kad su sva pitanja odobrena.',
                    ['status' => "Odobreno pitanja: {$counts['approved']}/{$counts['total']}."]);
            }
        }

        $data = [
            'category_id'        => $in['category_id'] ?? (int) $quiz['category_id'],
            'title'              => array_key_exists('title', $in) ? trim($in['title']) : $quiz['title'],
            'summary'            => array_key_exists('summary', $in) ? trim($in['summary']) : $quiz['summary'],
            'content'            => array_key_exists('content', $in) ? $this->cleanContent($in['content']) : $quiz['content'],
            'keywords'           => array_key_exists('keywords', $in) ? $this->nullIfEmpty($in['keywords']) : $quiz['keywords'],
            'image_path'         => $quiz['image_path'],
            'available_from'     => $quiz['available_from'],
            'available_until'    => $quiz['available_until'],
            'time_limit_seconds' => array_key_exists('time_limit_seconds', $in) ? $in['time_limit_seconds'] : $quiz['time_limit_seconds'],
            'single_attempt'     => (int) $quiz['single_attempt'],   // mijenja se samo u CMS-u, PATCH ga zadržava
            'friends_only'       => (int) $quiz['friends_only'],     // isto
        ];
        Quiz::update((int) $quiz['id'], $data);
        if (isset($in['status']) && $in['status'] !== $quiz['status']) {
            Quiz::setStatus((int) $quiz['id'], $in['status']);
            if ($in['status'] === 'published' && $quiz['published_at'] === null) {
                \App\Services\Notifier::quizPublished(['title' => $data['title']] + $quiz);
                \App\Services\QuizAnnouncement::onFirstPublish((int) $quiz['id'], $this->requireUser());   // samo admin
            }
        }
        ApiResponse::ok($this->detail(Quiz::findDetail((int) $quiz['id'])));
    }

    /** DELETE /api/v1/kvizovi/{id} — 204 bez tijela. */
    public function destroy(string $id): void
    {
        $quiz = $this->ownedQuiz($id);
        Quiz::delete((int) $quiz['id']);
        ImageUpload::delete($quiz['image_path']);
        ApiResponse::noContent();
    }

    // ---------- pomoćne metode ----------

    /** Objavljeni kviz, ili neobjavljeni ako ga traži autor/administrator. Inače 404 (ne otkrivamo da postoji). */
    private function visibleQuiz(string $rawId): array
    {
        $quiz = Quiz::findDetail($this->id($rawId));
        if ($quiz === null) {
            ApiResponse::error(404, 'Kviz ne postoji.');
        }
        if ($quiz['status'] !== 'published') {
            $user = $this->optionalUser();
            if ($user === null || !$this->canManage($user, $quiz)) {
                ApiResponse::error(404, 'Kviz ne postoji.');
            }
        }
        if (!Quiz::canView($quiz, $this->optionalUser())) {   // kviz samo za prijatelje autora
            ApiResponse::error(404, 'Kviz ne postoji.');
        }
        return $quiz;
    }

    /** Kviz koji token smije mijenjati: 401 bez tokena, 404 ako ne postoji, 403 ako je tuđi. */
    private function ownedQuiz(string $rawId): array
    {
        $user = $this->requireUser('creator', 'admin');
        $quiz = Quiz::findDetail($this->id($rawId));
        if ($quiz === null) {
            ApiResponse::error(404, 'Kviz ne postoji.');
        }
        if (!$this->canManage($user, $quiz)) {
            ApiResponse::error(403, 'Možete mijenjati samo vlastite kvizove.');
        }
        return $quiz;
    }

    private function canManage(array $user, array $quiz): bool
    {
        return $user['role'] === 'admin' || ($user['role'] === 'creator' && (int) $quiz['author_id'] === (int) $user['id']);
    }

    private function assertCategory(int $id): void
    {
        if (Category::find($id) === null) {
            ApiResponse::error(400, 'Podaci nisu ispravni.', ['category_id' => 'Kategorija ne postoji.']);
        }
    }

    private function cleanContent(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }
        $clean = HtmlSanitizer::clean($html);
        return trim(strip_tags($clean)) === '' ? null : $clean;
    }

    private function nullIfEmpty(?string $s): ?string
    {
        $s = $s === null ? null : trim($s);
        return $s === '' ? null : $s;
    }

    private ?int $dailyId = null;

    /** ID današnjeg kviza dana (ručno postavljen ili automatski izabran), dohvaća se jednom po zahtjevu. */
    private function dailyId(): int
    {
        return $this->dailyId ??= (int) (Quiz::dailyFor(date('Y-m-d'))['id'] ?? 0);
    }

    private function card(array $q): array
    {
        return [
            'id'             => (int) $q['id'],
            'title'          => $q['title'],
            'summary'        => $q['summary'],
            'category'       => ['id' => (int) $q['category_id'], 'name' => $q['category']],
            'author'         => $q['author'],
            'image_url'      => $q['image_path'] ? absolute_url('/' . $q['image_path']) : null,
            'question_count' => (int) $q['question_count'],
            'rating'         => ['average' => $q['avg_rating'] !== null ? (float) $q['avg_rating'] : null,
                                 'count' => (int) $q['rating_count']],
            'attempt_count'  => (int) $q['attempt_count'],
            'is_daily'       => (int) $q['id'] === $this->dailyId(),
            'friends_only'   => (bool) $q['friends_only'],
            'published_at'   => iso_date($q['published_at']),
            'url'            => absolute_url('/kvizovi/' . $q['id']),
        ];
    }

    private function detail(array $q): array
    {
        $questions = array_map(static fn (array $x): array => [
            'id'      => (int) $x['id'],
            'type'    => $x['type'],
            'text'    => $x['question_text'],
            // Točni odgovori se nikad ne šalju; za nadopunjavanje se ne šalju ni ponuđeni odgovori.
            'options' => $x['type'] === 'fill_in' ? [] : array_map(
                static fn (array $a): array => ['id' => (int) $a['id'], 'text' => $a['answer_text']],
                $x['answers']
            ),
        ], Question::approvedForQuiz((int) $q['id']));

        return [
            'id'                 => (int) $q['id'],
            'title'              => $q['title'],
            'summary'            => $q['summary'],
            'content'            => $q['content'],
            'keywords'           => $q['keywords'],
            'status'             => $q['status'],
            'category'           => ['id' => (int) $q['category_id'], 'name' => $q['category']],
            'author'             => $q['author'],
            'image_url'          => $q['image_path'] ? absolute_url('/' . $q['image_path']) : null,
            'time_limit_seconds' => $q['time_limit_seconds'] !== null ? (int) $q['time_limit_seconds'] : null,
            'single_attempt'     => (bool) $q['single_attempt'],
            'friends_only'       => (bool) $q['friends_only'],
            'available_from'     => iso_date($q['available_from']),
            'available_until'    => iso_date($q['available_until']),
            'created_at'         => iso_date($q['created_at']),
            'updated_at'         => iso_date($q['updated_at']),
            'published_at'       => iso_date($q['published_at']),
            'question_count'     => count($questions),
            'questions'          => $questions,
            'url'                => absolute_url('/kvizovi/' . $q['id']),
        ];
    }
}
