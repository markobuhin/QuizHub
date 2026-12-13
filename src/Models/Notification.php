<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/** Osobne obavijesti korisniku (vidi ih samo on, na stranici /moje-obavijesti). */
final class Notification
{
    /** @param int[] $userIds */
    public static function send(array $userIds, string $type, string $message, ?string $link): void
    {
        if ($userIds === []) {
            return;
        }
        $stmt = Database::pdo()->prepare(
            'INSERT INTO notifications (user_id, type, message, link) VALUES (:u, :t, :m, :l)'
        );
        $message = mb_substr($message, 0, 255);
        foreach (array_unique($userIds) as $userId) {
            $stmt->execute(['u' => $userId, 't' => $type, 'm' => $message, 'l' => $link]);
        }
    }

    public static function unreadCount(int $userId): int
    {
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :u AND is_read = 0');
        $stmt->execute(['u' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    public static function countForUser(int $userId): int
    {
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :u');
        $stmt->execute(['u' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    public static function forUser(int $userId, int $limit, int $offset): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM notifications WHERE user_id = :u ORDER BY created_at DESC, id DESC LIMIT :l OFFSET :o'
        );
        $stmt->bindValue(':u', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':l', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':o', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function markAllRead(int $userId): void
    {
        Database::pdo()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = :u AND is_read = 0')
            ->execute(['u' => $userId]);
    }

    /** Briše jednu obavijest, ali samo ako pripada tom korisniku (tuđa se ne može obrisati). */
    public static function deleteOne(int $userId, int $id): bool
    {
        $stmt = Database::pdo()->prepare('DELETE FROM notifications WHERE id = :id AND user_id = :u');
        $stmt->execute(['id' => $id, 'u' => $userId]);
        return $stmt->rowCount() > 0;
    }

    public static function deleteAll(int $userId): void
    {
        Database::pdo()->prepare('DELETE FROM notifications WHERE user_id = :u')->execute(['u' => $userId]);
    }
}
