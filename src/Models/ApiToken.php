<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Tokeni za vlastiti API. Korisnik vidi token samo jednom, pri izradi;
 * u bazi se čuva samo SHA-256 hash (kao lozinka: krađa baze ne otkriva tokene).
 */
final class ApiToken
{
    public const PREFIX = 'qh_';

    /** @return string token u čitljivom obliku (prikazuje se samo jednom) */
    public static function create(int $userId, string $name): string
    {
        $plain = self::PREFIX . bin2hex(random_bytes(24));
        Database::pdo()->prepare('INSERT INTO api_tokens (user_id, name, token_hash) VALUES (:u, :n, :h)')
            ->execute(['u' => $userId, 'n' => $name, 'h' => hash('sha256', $plain)]);
        return $plain;
    }

    /** Aktivni korisnik kojem token pripada (deaktivirani računi ne mogu koristiti API). */
    public static function userFor(string $plain): ?array
    {
        if (!preg_match('/^' . self::PREFIX . '[a-f0-9]{48}$/', $plain)) {
            return null;
        }
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'SELECT t.id AS token_id, u.id, u.username, u.is_active, r.name AS role
             FROM api_tokens t JOIN users u ON u.id = t.user_id JOIN roles r ON r.id = u.role_id
             WHERE t.token_hash = :h'
        );
        $stmt->execute(['h' => hash('sha256', $plain)]);
        $row = $stmt->fetch();
        if (!$row || !(int) $row['is_active']) {
            return null;
        }
        $pdo->prepare('UPDATE api_tokens SET last_used_at = NOW() WHERE id = :id')->execute(['id' => $row['token_id']]);
        return $row;
    }

    public static function forUser(int $userId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT id, name, created_at, last_used_at FROM api_tokens WHERE user_id = :u ORDER BY id DESC'
        );
        $stmt->execute(['u' => $userId]);
        return $stmt->fetchAll();
    }

    /** Briše samo vlastiti token. */
    public static function delete(int $id, int $userId): bool
    {
        $stmt = Database::pdo()->prepare('DELETE FROM api_tokens WHERE id = :id AND user_id = :u');
        $stmt->execute(['id' => $id, 'u' => $userId]);
        return $stmt->rowCount() > 0;
    }
}
