<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class User
{
    private const SELECT = 'SELECT u.*, r.name AS role, r.label AS role_label
                            FROM users u JOIN roles r ON r.id = u.role_id';

    public static function findById(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' WHERE u.id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public static function findByEmail(string $email): ?array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' WHERE u.email = :email');
        $stmt->execute(['email' => strtolower($email)]);
        return $stmt->fetch() ?: null;
    }

    public static function findByUsername(string $username): ?array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' WHERE u.username = :u');
        $stmt->execute(['u' => $username]);
        return $stmt->fetch() ?: null;
    }

    /** @return int[] */
    public static function activeAdminIds(): array
    {
        return array_map('intval', Database::pdo()->query(
            "SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.name = 'admin' AND u.is_active = 1"
        )->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function emailExists(string $email, ?int $exceptId = null): bool
    {
        $stmt = Database::pdo()->prepare('SELECT 1 FROM users WHERE email = :e AND id <> :id LIMIT 1');
        $stmt->execute(['e' => strtolower($email), 'id' => $exceptId ?? 0]);
        return (bool) $stmt->fetchColumn();
    }

    public static function usernameExists(string $username, ?int $exceptId = null): bool
    {
        $stmt = Database::pdo()->prepare('SELECT 1 FROM users WHERE username = :u AND id <> :id LIMIT 1');
        $stmt->execute(['u' => $username, 'id' => $exceptId ?? 0]);
        return (bool) $stmt->fetchColumn();
    }

    /** Nova registracija uvijek dobiva osnovnu ulogu; korisnik ne može sam odabrati ovlasti. */
    public static function create(string $username, string $email, string $password): int
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "INSERT INTO users (username, email, password_hash, role_id)
             VALUES (:u, :e, :p, (SELECT id FROM roles WHERE name = 'user'))"
        );
        $stmt->execute([
            'u' => $username,
            'e' => strtolower($email),
            'p' => password_hash($password, PASSWORD_DEFAULT),
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function updateProfile(int $id, string $username, string $email): void
    {
        $stmt = Database::pdo()->prepare('UPDATE users SET username = :u, email = :e WHERE id = :id');
        $stmt->execute(['u' => $username, 'e' => strtolower($email), 'id' => $id]);
    }

    public static function updatePassword(int $id, string $password): void
    {
        $stmt = Database::pdo()->prepare('UPDATE users SET password_hash = :p WHERE id = :id');
        $stmt->execute(['p' => password_hash($password, PASSWORD_DEFAULT), 'id' => $id]);
    }

    // ---------- administracija korisnika ----------

    public static function roles(): array
    {
        return Database::pdo()->query('SELECT name, label FROM roles ORDER BY id')->fetchAll();
    }

    private static function likeTerm(string $search): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
    }

    public static function countSearch(string $search): int
    {
        $like = self::likeTerm($search);
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM users WHERE username LIKE :a OR email LIKE :b');
        $stmt->execute(['a' => $like, 'b' => $like]);
        return (int) $stmt->fetchColumn();
    }

    public static function search(string $search, int $limit, int $offset): array
    {
        $like = self::likeTerm($search);
        $stmt = Database::pdo()->prepare(
            'SELECT u.id, u.username, u.email, u.is_active, u.created_at, r.name AS role, r.label AS role_label
             FROM users u JOIN roles r ON r.id = u.role_id
             WHERE u.username LIKE :a OR u.email LIKE :b
             ORDER BY u.id LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':a', $like);
        $stmt->bindValue(':b', $like);
        $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function setRole(int $id, string $role): void
    {
        Database::pdo()->prepare('UPDATE users SET role_id = (SELECT id FROM roles WHERE name = :r) WHERE id = :id')
            ->execute(['r' => $role, 'id' => $id]);
    }

    public static function setActive(int $id, bool $active): void
    {
        Database::pdo()->prepare('UPDATE users SET is_active = :a WHERE id = :id')
            ->execute(['a' => (int) $active, 'id' => $id]);
    }
}
