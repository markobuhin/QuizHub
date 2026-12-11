<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\ApiResponse;
use App\Core\JsonSchema;
use App\Models\ApiToken;
use JsonException;

/**
 * Zajednička logika vlastitog REST API-ja.
 * Autentifikacija: zaglavlje "Authorization: Bearer <token>" (token se izrađuje na stranici profila).
 * API ne koristi kolačiće sesije za ovlasti, pa CSRF zaštita ovdje nije potrebna.
 */
abstract class ApiController
{
    private const MAX_BODY_BYTES = 1_000_000;
    private ?array $apiUser = null;
    private bool $userLoaded = false;

    /** Korisnik iz tokena ili null (bez tokena). Neispravan token je uvijek 401. */
    protected function optionalUser(): ?array
    {
        if ($this->userLoaded) {
            return $this->apiUser;
        }
        $this->userLoaded = true;

        $token = $this->bearerToken();
        if ($token === null) {
            return null;
        }
        $this->apiUser = ApiToken::userFor($token);
        if ($this->apiUser === null) {
            ApiResponse::error(401, 'API token nije ispravan ili je račun deaktiviran.', [], ['WWW-Authenticate' => 'Bearer']);
        }
        return $this->apiUser;
    }

    protected function requireUser(string ...$roles): array
    {
        $user = $this->optionalUser();
        if ($user === null) {
            ApiResponse::error(401, 'Potrebna je autentifikacija (Authorization: Bearer <token>).', [], ['WWW-Authenticate' => 'Bearer']);
        }
        if ($roles !== [] && !in_array($user['role'], $roles, true)) {
            ApiResponse::error(403, 'Nemate ovlasti za ovu radnju.');
        }
        return $user;
    }

    private function bearerToken(): ?string
    {
        // Apache s mod_php ponekad ne prosljeđuje Authorization u $_SERVER, pa postoji i rezervna provjera.
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if ($header === '' && function_exists('apache_request_headers')) {
            foreach (apache_request_headers() as $name => $value) {
                if (strcasecmp($name, 'Authorization') === 0) {
                    $header = $value;
                }
            }
        }
        if (preg_match('/^Bearer\s+(\S+)$/i', trim((string) $header), $m)) {
            return $m[1];
        }
        return null;
    }

    /** Čita JSON tijelo zahtjeva i provjerava ga prema JSON Schemi iz docs/schemas. */
    protected function jsonBody(string $schemaFile): array
    {
        $type = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if (!str_starts_with($type, 'application/json')) {
            ApiResponse::error(415, 'Tijelo zahtjeva mora biti JSON (Content-Type: application/json).');
        }
        $raw = (string) file_get_contents('php://input', false, null, 0, self::MAX_BODY_BYTES + 1);
        if (strlen($raw) > self::MAX_BODY_BYTES) {
            ApiResponse::error(413, 'Tijelo zahtjeva je preveliko.');
        }
        try {
            $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            ApiResponse::error(400, 'Tijelo zahtjeva nije ispravan JSON.');
        }

        $errors = JsonSchema::fromFile(ROOT_PATH . '/docs/schemas/' . $schemaFile)->validate($data);
        if ($errors !== []) {
            ApiResponse::error(400, 'Podaci nisu ispravni.', $errors);
        }
        return $data;
    }

    protected function id(string $raw): int
    {
        if (!ctype_digit($raw) || (int) $raw < 1) {
            ApiResponse::error(404, 'Zapis ne postoji.');
        }
        return (int) $raw;
    }

    /** Cijeli broj iz query stringa u zadanom rasponu; neispravna vrijednost je 400. */
    protected function queryInt(string $key, int $default, int $min, int $max): int
    {
        $raw = $_GET[$key] ?? null;
        if ($raw === null || $raw === '') {
            return $default;
        }
        if (!is_string($raw) || !ctype_digit($raw) || (int) $raw < $min || (int) $raw > $max) {
            ApiResponse::error(400, 'Neispravan parametar.', [$key => "Mora biti cijeli broj između $min i $max."]);
        }
        return (int) $raw;
    }
}
