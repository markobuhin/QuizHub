<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class Friendship
{
    public static function between(int $a, int $b): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM friendships
             WHERE (requester_id = :a1 AND addressee_id = :b1) OR (requester_id = :b2 AND addressee_id = :a2)
             LIMIT 1'
        );
        $stmt->execute(['a1' => $a, 'b1' => $b, 'a2' => $a, 'b2' => $b]);
        return $stmt->fetch() ?: null;
    }

    public static function friendIds(int $userId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT IF(f.requester_id = :u1, f.addressee_id, f.requester_id) AS friend_id
             FROM friendships f
             JOIN users u ON u.id = IF(f.requester_id = :u2, f.addressee_id, f.requester_id)
             WHERE f.status = 'accepted' AND (f.requester_id = :u3 OR f.addressee_id = :u4) AND u.is_active = 1"
        );
        $stmt->execute(['u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'u4' => $userId]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function friends(int $userId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT f.id, f.created_at, u.id AS user_id, u.username, r.name AS role, r.label AS role_label
             FROM friendships f
             JOIN users u ON u.id = IF(f.requester_id = :u1, f.addressee_id, f.requester_id)
             JOIN roles r ON r.id = u.role_id
             WHERE f.status = 'accepted' AND (f.requester_id = :u2 OR f.addressee_id = :u3)
             ORDER BY u.username"
        );
        $stmt->execute(['u1' => $userId, 'u2' => $userId, 'u3' => $userId]);
        return $stmt->fetchAll();
    }

    public static function incoming(int $userId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT f.id, f.created_at, u.username FROM friendships f JOIN users u ON u.id = f.requester_id
             WHERE f.addressee_id = :u AND f.status = 'pending' ORDER BY f.created_at DESC"
        );
        $stmt->execute(['u' => $userId]);
        return $stmt->fetchAll();
    }

    public static function outgoing(int $userId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT f.id, f.created_at, u.username FROM friendships f JOIN users u ON u.id = f.addressee_id
             WHERE f.requester_id = :u AND f.status = 'pending' ORDER BY f.created_at DESC"
        );
        $stmt->execute(['u' => $userId]);
        return $stmt->fetchAll();
    }

    public static function request(int $from, int $to): void
    {
        Database::pdo()->prepare('INSERT INTO friendships (requester_id, addressee_id) VALUES (:f, :t)')
            ->execute(['f' => $from, 't' => $to]);
    }

    public static function accept(int $id, int $userId): ?int
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare("SELECT requester_id FROM friendships WHERE id = :id AND addressee_id = :u AND status = 'pending'");
        $stmt->execute(['id' => $id, 'u' => $userId]);
        $requester = $stmt->fetchColumn();
        if ($requester === false) {
            return null;
        }
        $upd = $pdo->prepare("UPDATE friendships SET status = 'accepted' WHERE id = :id AND status = 'pending'");
        $upd->execute(['id' => $id]);
        return $upd->rowCount() === 1 ? (int) $requester : null;
    }

    public static function remove(int $id, int $userId): bool
    {
        $stmt = Database::pdo()->prepare(
            'DELETE FROM friendships WHERE id = :id AND (requester_id = :u1 OR addressee_id = :u2)'
        );
        $stmt->execute(['id' => $id, 'u1' => $userId, 'u2' => $userId]);
        return $stmt->rowCount() === 1;
    }
}
