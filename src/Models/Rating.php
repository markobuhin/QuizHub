<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/** Ocjene (1–5) i komentari kvizova. Jedan zapis po korisniku i kvizu. */
final class Rating
{
    /** @return array{avg:float|null, count:int} */
    public static function summary(int $quizId): array
    {
        $stmt = Database::pdo()->prepare('SELECT AVG(rating) AS avg, COUNT(*) AS cnt FROM quiz_ratings WHERE quiz_id = :q');
        $stmt->execute(['q' => $quizId]);
        $row = $stmt->fetch();
        return ['avg' => $row['avg'] !== null ? round((float) $row['avg'], 1) : null, 'count' => (int) $row['cnt']];
    }

    public static function forQuiz(int $quizId, int $limit = 50): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT r.*, u.username FROM quiz_ratings r JOIN users u ON u.id = r.user_id
             WHERE r.quiz_id = :q AND u.is_active = 1
             ORDER BY r.updated_at DESC, r.id DESC LIMIT :l'
        );
        $stmt->bindValue(':q', $quizId, PDO::PARAM_INT);
        $stmt->bindValue(':l', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM quiz_ratings WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    public static function forUser(int $quizId, int $userId): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM quiz_ratings WHERE quiz_id = :q AND user_id = :u');
        $stmt->execute(['q' => $quizId, 'u' => $userId]);
        return $stmt->fetch() ?: null;
    }

    /** Nova ocjena ili izmjena postojeće (jedinstveni ključ quiz_id + user_id). */
    public static function save(int $quizId, int $userId, int $rating, ?string $comment): void
    {
        Database::pdo()->prepare(
            'INSERT INTO quiz_ratings (quiz_id, user_id, rating, comment) VALUES (:q, :u, :r, :c)
             ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment)'
        )->execute(['q' => $quizId, 'u' => $userId, 'r' => $rating, 'c' => $comment]);
    }

    public static function delete(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM quiz_ratings WHERE id = :id')->execute(['id' => $id]);
    }
}
