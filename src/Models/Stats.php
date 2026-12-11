<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/** Upiti za administratorsku statistiku (samo čitanje, agregati). */
final class Stats
{
    /** @return array<string,int|float|null> */
    public static function totals(): array
    {
        $pdo = Database::pdo();
        $row = $pdo->query(
            "SELECT
                (SELECT COUNT(*) FROM users WHERE is_active = 1) AS users,
                (SELECT COUNT(*) FROM quizzes WHERE status = 'published') AS quizzes,
                (SELECT COUNT(*) FROM quiz_attempts WHERE finished_at IS NOT NULL) AS attempts,
                (SELECT AVG(accuracy) FROM quiz_attempts WHERE finished_at IS NOT NULL) AS avg_accuracy,
                (SELECT COUNT(*) FROM quiz_ratings) AS ratings,
                (SELECT AVG(rating) FROM quiz_ratings) AS avg_rating,
                (SELECT COUNT(*) FROM challenges) AS challenges"
        )->fetch();
        return [
            'users'        => (int) $row['users'],
            'quizzes'      => (int) $row['quizzes'],
            'attempts'     => (int) $row['attempts'],
            'avg_accuracy' => $row['avg_accuracy'] !== null ? round((float) $row['avg_accuracy'], 1) : null,
            'ratings'      => (int) $row['ratings'],
            'avg_rating'   => $row['avg_rating'] !== null ? round((float) $row['avg_rating'], 1) : null,
            'challenges'   => (int) $row['challenges'],
        ];
    }

    /** Aktivni korisnici po ulogama. @return array<int,array{label:string,value:int}> */
    public static function usersByRole(): array
    {
        return array_map(static fn ($r) => ['label' => $r['label'], 'value' => (int) $r['n']], Database::pdo()->query(
            'SELECT r.label, COUNT(u.id) AS n FROM roles r
             LEFT JOIN users u ON u.role_id = r.id AND u.is_active = 1
             GROUP BY r.id, r.label ORDER BY r.id'
        )->fetchAll());
    }

    /**
     * Broj predanih kvizova po danu za zadnjih $days dana (uključujući dane bez rješavanja).
     * @return array<int,array{date:string,value:int}>
     */
    public static function attemptsPerDay(int $days = 14): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT DATE(finished_at) AS d, COUNT(*) AS n FROM quiz_attempts
             WHERE finished_at IS NOT NULL AND finished_at >= CURDATE() - INTERVAL :days DAY
             GROUP BY DATE(finished_at)'
        );
        $stmt->bindValue(':days', $days - 1, \PDO::PARAM_INT);
        $stmt->execute();
        $byDate = array_column($stmt->fetchAll(), 'n', 'd');

        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i day"));
            $out[] = ['date' => $d, 'value' => (int) ($byDate[$d] ?? 0)];
        }
        return $out;
    }

    /** Prosječna točnost po kategoriji (samo kategorije s barem jednim rješavanjem). */
    public static function accuracyByCategory(): array
    {
        return array_map(static fn ($r) => [
            'label' => $r['name'], 'value' => round((float) $r['acc'], 1), 'n' => (int) $r['n'],
        ], Database::pdo()->query(
            'SELECT c.name, AVG(a.accuracy) AS acc, COUNT(a.id) AS n
             FROM categories c
             JOIN quizzes q ON q.category_id = c.id
             JOIN quiz_attempts a ON a.quiz_id = q.id AND a.finished_at IS NOT NULL
             GROUP BY c.id, c.name ORDER BY acc DESC'
        )->fetchAll());
    }

    /** Broj ocjena po vrijednosti 5..1. */
    public static function ratingDistribution(): array
    {
        $rows = array_column(Database::pdo()->query(
            'SELECT rating, COUNT(*) AS n FROM quiz_ratings GROUP BY rating'
        )->fetchAll(), 'n', 'rating');
        $out = [];
        for ($r = 5; $r >= 1; $r--) {
            $out[] = ['label' => str_repeat('★', $r), 'sr' => "$r od 5", 'value' => (int) ($rows[$r] ?? 0)];
        }
        return $out;
    }

    /** Najrješavaniji objavljeni kvizovi. */
    public static function topQuizzes(int $limit = 5): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT q.id, q.title, u.username AS author,
                    COUNT(a.id) AS attempts, AVG(a.accuracy) AS acc,
                    (SELECT AVG(r.rating) FROM quiz_ratings r WHERE r.quiz_id = q.id) AS rating
             FROM quizzes q
             JOIN users u ON u.id = q.author_id
             JOIN quiz_attempts a ON a.quiz_id = q.id AND a.finished_at IS NOT NULL
             WHERE q.status = 'published'
             GROUP BY q.id, q.title, u.username
             ORDER BY attempts DESC, acc DESC LIMIT :l"
        );
        $stmt->bindValue(':l', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }
}
