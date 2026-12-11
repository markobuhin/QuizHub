<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

/**
 * Izazovi prijatelju. Izazivač šalje svoj najbolji rezultat; kad izazvani preda kviz,
 * izazov se zatvara i rezultati se uspoređuju (veća točnost, pa kraće vrijeme).
 */
final class Challenge
{
    private const SELECT = 'SELECT c.*, q.title AS quiz_title,
            u1.username AS challenger, u2.username AS challenged,
            a1.score AS c1_score, a1.total AS c1_total, a1.accuracy AS c1_accuracy, a1.time_taken_seconds AS c1_time,
            a2.score AS c2_score, a2.total AS c2_total, a2.accuracy AS c2_accuracy, a2.time_taken_seconds AS c2_time
        FROM challenges c
        JOIN quizzes q ON q.id = c.quiz_id
        JOIN users u1 ON u1.id = c.challenger_id
        JOIN users u2 ON u2.id = c.challenged_id
        JOIN quiz_attempts a1 ON a1.id = c.challenger_attempt_id
        LEFT JOIN quiz_attempts a2 ON a2.id = c.challenged_attempt_id';

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' WHERE c.id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** Broj primljenih izazova koji čekaju (za izbornik). */
    public static function pendingCount(int $userId): int
    {
        $stmt = Database::pdo()->prepare("SELECT COUNT(*) FROM challenges WHERE challenged_id = :u AND status = 'pending'");
        $stmt->execute(['u' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    public static function hasPending(int $quizId, int $challengerId, int $challengedId): bool
    {
        $stmt = Database::pdo()->prepare(
            "SELECT 1 FROM challenges WHERE quiz_id = :q AND challenger_id = :a AND challenged_id = :b AND status = 'pending'"
        );
        $stmt->execute(['q' => $quizId, 'a' => $challengerId, 'b' => $challengedId]);
        return (bool) $stmt->fetchColumn();
    }

    public static function create(int $quizId, int $challengerId, int $challengedId, int $attemptId): int
    {
        $pdo = Database::pdo();
        $pdo->prepare(
            'INSERT INTO challenges (quiz_id, challenger_id, challenged_id, challenger_attempt_id) VALUES (:q, :a, :b, :t)'
        )->execute(['q' => $quizId, 'a' => $challengerId, 'b' => $challengedId, 't' => $attemptId]);
        return (int) $pdo->lastInsertId();
    }

    /** Svi izazovi u kojima korisnik sudjeluje (primljeni i poslani), najnoviji prvi. */
    public static function forUser(int $userId, int $limit = 50): array
    {
        $stmt = Database::pdo()->prepare(
            self::SELECT . ' WHERE c.challenger_id = :u1 OR c.challenged_id = :u2 ORDER BY c.created_at DESC, c.id DESC LIMIT :l'
        );
        $stmt->bindValue(':u1', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':u2', $userId, \PDO::PARAM_INT);
        $stmt->bindValue(':l', $limit, \PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Izazvani je predao kviz: zatvara sve njegove otvorene izazove za taj kviz.
     * @return int[] ID-jevi zatvorenih izazova
     */
    public static function completeWith(int $quizId, int $userId, int $attemptId): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare("SELECT id FROM challenges WHERE quiz_id = :q AND challenged_id = :u AND status = 'pending'");
        $stmt->execute(['q' => $quizId, 'u' => $userId]);
        $ids = array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));

        $upd = $pdo->prepare(
            "UPDATE challenges SET status = 'completed', challenged_attempt_id = :a, completed_at = NOW()
             WHERE id = :id AND status = 'pending'"
        );
        $done = [];
        foreach ($ids as $id) {
            $upd->execute(['a' => $attemptId, 'id' => $id]);
            if ($upd->rowCount() === 1) {
                $done[] = $id;
            }
        }
        return $done;
    }

    public static function decline(int $id, int $userId): bool
    {
        $stmt = Database::pdo()->prepare(
            "UPDATE challenges SET status = 'declined', completed_at = NOW()
             WHERE id = :id AND challenged_id = :u AND status = 'pending'"
        );
        $stmt->execute(['id' => $id, 'u' => $userId]);
        return $stmt->rowCount() === 1;
    }

    /** Izazovi zatvoreni određenim pokušajem (za stranicu rezultata). */
    public static function completedByAttempt(int $attemptId): array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' WHERE c.challenged_attempt_id = :a');
        $stmt->execute(['a' => $attemptId]);
        return $stmt->fetchAll();
    }

    /**
     * Pobjednik završenog izazova: 'challenger', 'challenged' ili 'draw'.
     * Veća točnost pobjeđuje; uz jednaku točnost pobjeđuje kraće vrijeme.
     */
    public static function winner(array $c): string
    {
        $a1 = (float) $c['c1_accuracy'];
        $a2 = (float) $c['c2_accuracy'];
        if (abs($a1 - $a2) > 0.001) {
            return $a1 > $a2 ? 'challenger' : 'challenged';
        }
        $t1 = $c['c1_time'] === null ? PHP_INT_MAX : (int) $c['c1_time'];
        $t2 = $c['c2_time'] === null ? PHP_INT_MAX : (int) $c['c2_time'];
        if ($t1 === $t2) {
            return 'draw';
        }
        return $t1 < $t2 ? 'challenger' : 'challenged';
    }
}
