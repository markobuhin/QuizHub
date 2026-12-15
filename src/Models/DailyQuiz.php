<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use Throwable;

/**
 * Kviz dana: raspored (daily_quizzes, jedan kviz po danu) koji određuje administrator
 * i prijedlozi kreatora (daily_proposals) koje administrator odobri za datum ili odbije.
 */
final class DailyQuiz
{
    // ---------- raspored ----------

    /** Ručno postavljeni kvizovi za raspon dana, ključ je datum (Y-m-d). */
    public static function scheduleBetween(string $from, string $to): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT d.day, d.quiz_id, q.title, q.status, u.username AS chosen_by_name
             FROM daily_quizzes d JOIN quizzes q ON q.id = d.quiz_id LEFT JOIN users u ON u.id = d.chosen_by
             WHERE d.day BETWEEN :f AND :t ORDER BY d.day'
        );
        $stmt->execute(['f' => $from, 't' => $to]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $out[$row['day']] = $row;
        }
        return $out;
    }

    /** Postavlja (ili zamjenjuje) kviz za dan. Vraća true ako je taj dan već imao kviz. */
    public static function assign(string $day, int $quizId, int $adminId, ?int $proposalId = null): bool
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT 1 FROM daily_quizzes WHERE day = :d');
        $stmt->execute(['d' => $day]);
        $replaced = (bool) $stmt->fetchColumn();
        $pdo->prepare(
            'INSERT INTO daily_quizzes (day, quiz_id, chosen_by, proposal_id) VALUES (:d, :q, :a, :p)
             ON DUPLICATE KEY UPDATE quiz_id = VALUES(quiz_id), chosen_by = VALUES(chosen_by),
                                     proposal_id = VALUES(proposal_id), created_at = NOW()'
        )->execute(['d' => $day, 'q' => $quizId, 'a' => $adminId, 'p' => $proposalId]);
        return $replaced;
    }

    public static function clear(string $day): bool
    {
        $stmt = Database::pdo()->prepare('DELETE FROM daily_quizzes WHERE day = :d');
        $stmt->execute(['d' => $day]);
        return $stmt->rowCount() === 1;
    }

    /** Nadolazeći dani (od danas) za koje je kviz postavljen. @return string[] */
    public static function upcomingForQuiz(int $quizId): array
    {
        $stmt = Database::pdo()->prepare('SELECT day FROM daily_quizzes WHERE quiz_id = :q AND day >= CURDATE() ORDER BY day');
        $stmt->execute(['q' => $quizId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    // ---------- prijedlozi kreatora ----------

    public static function propose(int $quizId, int $userId, ?string $note): int
    {
        $pdo = Database::pdo();
        $pdo->prepare('INSERT INTO daily_proposals (quiz_id, user_id, note) VALUES (:q, :u, :n)')
            ->execute(['q' => $quizId, 'u' => $userId, 'n' => $note]);
        return (int) $pdo->lastInsertId();
    }

    public static function hasPending(int $quizId): bool
    {
        $stmt = Database::pdo()->prepare("SELECT 1 FROM daily_proposals WHERE quiz_id = :q AND status = 'pending'");
        $stmt->execute(['q' => $quizId]);
        return (bool) $stmt->fetchColumn();
    }

    public static function latestProposal(int $quizId): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM daily_proposals WHERE quiz_id = :q ORDER BY id DESC LIMIT 1');
        $stmt->execute(['q' => $quizId]);
        return $stmt->fetch() ?: null;
    }

    public static function findProposal(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT p.*, q.title AS quiz_title, q.status AS quiz_status, q.friends_only AS quiz_friends_only, u.username
             FROM daily_proposals p JOIN quizzes q ON q.id = p.quiz_id JOIN users u ON u.id = p.user_id
             WHERE p.id = :id'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** Prijedlozi koji čekaju odluku, najstariji prvi. */
    public static function pendingProposals(): array
    {
        return Database::pdo()->query(
            "SELECT p.*, q.title AS quiz_title, q.status AS quiz_status, u.username,
                    (SELECT ROUND(AVG(r.rating), 1) FROM quiz_ratings r WHERE r.quiz_id = q.id) AS avg_rating,
                    (SELECT COUNT(*) FROM quiz_attempts a WHERE a.quiz_id = q.id AND a.finished_at IS NOT NULL) AS attempts
             FROM daily_proposals p JOIN quizzes q ON q.id = p.quiz_id JOIN users u ON u.id = p.user_id
             WHERE p.status = 'pending' ORDER BY p.created_at, p.id"
        )->fetchAll();
    }

    public static function pendingCount(): int
    {
        return (int) Database::pdo()->query("SELECT COUNT(*) FROM daily_proposals WHERE status = 'pending'")->fetchColumn();
    }

    /** Zadnje odluke (za pregled na stranici administratora). */
    public static function recentDecisions(int $limit = 5): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT p.*, q.title AS quiz_title, u.username,
                    (SELECT MIN(d.day) FROM daily_quizzes d WHERE d.proposal_id = p.id) AS day
             FROM daily_proposals p JOIN quizzes q ON q.id = p.quiz_id JOIN users u ON u.id = p.user_id
             WHERE p.status <> 'pending' ORDER BY p.decided_at DESC, p.id DESC LIMIT :l"
        );
        $stmt->bindValue(':l', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /**
     * Odobravanje prijedloga: zatvara prijedlog i postavlja kviz za dan u jednoj transakciji.
     * Vraća null ako je prijedlog već obrađen, inače true/false je li dan već imao kviz.
     */
    public static function acceptProposal(int $proposalId, string $day, int $adminId): ?bool
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT quiz_id FROM daily_proposals WHERE id = :id AND status = 'pending' FOR UPDATE");
            $stmt->execute(['id' => $proposalId]);
            $quizId = $stmt->fetchColumn();
            if ($quizId === false) {
                $pdo->rollBack();
                return null;
            }
            $pdo->prepare("UPDATE daily_proposals SET status = 'accepted', decided_at = NOW(), decided_by = :a WHERE id = :id")
                ->execute(['a' => $adminId, 'id' => $proposalId]);
            $replaced = self::assign($day, (int) $quizId, $adminId, $proposalId);
            $pdo->commit();
            return $replaced;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function rejectProposal(int $proposalId, int $adminId): bool
    {
        $stmt = Database::pdo()->prepare(
            "UPDATE daily_proposals SET status = 'rejected', decided_at = NOW(), decided_by = :a
             WHERE id = :id AND status = 'pending'"
        );
        $stmt->execute(['a' => $adminId, 'id' => $proposalId]);
        return $stmt->rowCount() === 1;
    }
}
