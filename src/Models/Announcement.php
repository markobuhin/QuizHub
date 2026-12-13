<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/** Obavijesti (modul vijesti): objavljuje ih administrator, javno su vidljive samo objavljene. */
final class Announcement
{
    private const SELECT = 'SELECT a.*, u.username AS author, q.title AS quiz_title, q.status AS quiz_status,
               c.name AS category
        FROM announcements a
        JOIN users u ON u.id = a.author_id
        LEFT JOIN quizzes q ON q.id = a.quiz_id
        LEFT JOIN categories c ON c.id = a.category_id';

    /**
     * WHERE za javni popis: samo objavljene, pretraga po naslovu, sadržaju ili kategoriji (svaka riječ mora postojati)
     * i filtar po kategoriji.
     * @return array{0:string,1:array<string,int|string>}
     */
    private static function publishedWhere(string $search, ?int $categoryId): array
    {
        $where = ["a.status = 'published'"];
        $params = [];

        $words = array_slice(preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5);
        foreach ($words as $i => $word) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $word) . '%';
            $where[] = "(a.title LIKE :w{$i}a OR a.content LIKE :w{$i}b OR c.name LIKE :w{$i}c)";
            $params["w{$i}a"] = $like;
            $params["w{$i}b"] = $like;
            $params["w{$i}c"] = $like;
        }
        if ($categoryId !== null) {
            $where[] = 'a.category_id = :cat';
            $params['cat'] = $categoryId;
        }
        return [implode(' AND ', $where), $params];
    }

    public static function countPublished(string $search = '', ?int $categoryId = null): int
    {
        [$where, $params] = self::publishedWhere($search, $categoryId);
        $stmt = Database::pdo()->prepare("SELECT COUNT(*) FROM announcements a LEFT JOIN categories c ON c.id = a.category_id WHERE $where");
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public static function published(int $limit, int $offset = 0, string $search = '', ?int $categoryId = null): array
    {
        [$where, $params] = self::publishedWhere($search, $categoryId);
        $stmt = Database::pdo()->prepare(
            self::SELECT . " WHERE $where ORDER BY a.published_at DESC, a.id DESC LIMIT :l OFFSET :o"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':l', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':o', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' WHERE a.id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public static function countAll(): int
    {
        return (int) Database::pdo()->query('SELECT COUNT(*) FROM announcements')->fetchColumn();
    }

    public static function all(int $limit, int $offset): array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' ORDER BY a.updated_at DESC, a.id DESC LIMIT :l OFFSET :o');
        $stmt->bindValue(':l', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':o', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function create(int $authorId, string $title, string $content, ?int $quizId, ?int $categoryId): int
    {
        $pdo = Database::pdo();
        $pdo->prepare(
            'INSERT INTO announcements (author_id, quiz_id, category_id, title, content) VALUES (:a, :q, :cat, :t, :c)'
        )->execute(['a' => $authorId, 'q' => $quizId, 'cat' => $categoryId, 't' => $title, 'c' => $content]);
        return (int) $pdo->lastInsertId();
    }

    public static function update(int $id, string $title, string $content, ?int $quizId, ?int $categoryId): void
    {
        Database::pdo()->prepare(
            'UPDATE announcements SET title = :t, content = :c, quiz_id = :q, category_id = :cat WHERE id = :id'
        )->execute(['t' => $title, 'c' => $content, 'q' => $quizId, 'cat' => $categoryId, 'id' => $id]);
    }

    public static function setStatus(int $id, string $status): void
    {
        Database::pdo()->prepare(
            "UPDATE announcements SET status = :s,
                    published_at = IF(:s2 = 'published', COALESCE(published_at, NOW()), published_at)
             WHERE id = :id"
        )->execute(['s' => $status, 's2' => $status, 'id' => $id]);
    }

    public static function delete(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM announcements WHERE id = :id')->execute(['id' => $id]);
    }
    /** Objavljene obavijesti koje korisnik još nije vidio (za karticu "Novosti" u prozorčiću sa zvoncem). */
    public static function unseenFor(int $userId, int $limit): array
    {
        $stmt = Database::pdo()->prepare(
            self::SELECT . " WHERE a.status = 'published'
                AND NOT EXISTS (SELECT 1 FROM announcement_reads r WHERE r.announcement_id = a.id AND r.user_id = :u)
              ORDER BY a.published_at DESC, a.id DESC LIMIT :l"
        );
        $stmt->bindValue(':u', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':l', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function countUnseen(int $userId): int
    {
        $stmt = Database::pdo()->prepare(
            "SELECT COUNT(*) FROM announcements a WHERE a.status = 'published'
               AND NOT EXISTS (SELECT 1 FROM announcement_reads r WHERE r.announcement_id = a.id AND r.user_id = :u)"
        );
        $stmt->execute(['u' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    /** Označi obavijest viđenom (otvaranje ili ✕ u prozorčiću). Ponovno označavanje ne radi ništa. */
    public static function markSeen(int $userId, int $announcementId): void
    {
        Database::pdo()->prepare('INSERT IGNORE INTO announcement_reads (user_id, announcement_id) VALUES (:u, :a)')
            ->execute(['u' => $userId, 'a' => $announcementId]);
    }
}
