<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use Throwable;

/** Pokušaji rješavanja kviza, bodovanje i rang lista. */
final class Attempt
{
    /** Dodatno vrijeme (sekunde) za kašnjenje mreže pri predaji kviza s vremenskim ograničenjem. */
    public const GRACE_SECONDS = 10;

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT a.*, q.title AS quiz_title, q.time_limit_seconds
             FROM quiz_attempts a JOIN quizzes q ON q.id = a.quiz_id
             WHERE a.id = :id'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** Nezavršeni pokušaj korisnika za kviz (za nastavak rješavanja). */
    public static function findUnfinished(int $quizId, int $userId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM quiz_attempts WHERE quiz_id = :q AND user_id = :u AND finished_at IS NULL
             ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute(['q' => $quizId, 'u' => $userId]);
        return $stmt->fetch() ?: null;
    }

    public static function start(int $quizId, int $userId): int
    {
        $pdo = Database::pdo();
        $pdo->prepare('INSERT INTO quiz_attempts (quiz_id, user_id, started_at) VALUES (:q, :u, NOW())')
            ->execute(['q' => $quizId, 'u' => $userId]);
        return (int) $pdo->lastInsertId();
    }

    /** Broj sekundi od početka pokušaja (računa baza, da vrijeme ne ovisi o pregledniku). */
    public static function elapsedSeconds(int $attemptId): int
    {
        $stmt = Database::pdo()->prepare('SELECT TIMESTAMPDIFF(SECOND, started_at, NOW()) FROM quiz_attempts WHERE id = :id');
        $stmt->execute(['id' => $attemptId]);
        return max(0, (int) $stmt->fetchColumn());
    }

    /**
     * Ocjenjuje predane odgovore i zaključava pokušaj.
     * Sve se sprema u jednoj transakciji: ili su spremljeni svi odgovori i rezultat, ili ništa.
     *
     * @param list<array> $questions odobrena pitanja s odgovorima (Question::forQuiz)
     * @param array<int, mixed> $submitted question_id => string (id odgovora / tekst) ili list<string> (više id-ova)
     * @param bool $expired ako je vrijeme isteklo, odgovori se ne priznaju
     * @return bool false ako je pokušaj već bio završen (npr. dvostruka predaja)
     */
    public static function finish(int $attemptId, array $questions, array $submitted, int $timeTaken, bool $expired): bool
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            // Zaključaj redak da dvije istovremene predaje ne upišu rezultat dvaput.
            $stmt = $pdo->prepare('SELECT finished_at FROM quiz_attempts WHERE id = :id FOR UPDATE');
            $stmt->execute(['id' => $attemptId]);
            if ($stmt->fetchColumn() !== null) {
                $pdo->rollBack();
                return false;
            }

            $insert = $pdo->prepare(
                'INSERT INTO attempt_answers (attempt_id, question_id, given_answer, is_correct) VALUES (:a, :q, :g, :c)'
            );
            $score = 0;
            foreach ($questions as $q) {
                $raw = $expired ? null : ($submitted[(int) $q['id']] ?? null);
                [$given, $correct] = self::grade($q, $raw);
                $score += (int) $correct;
                $insert->execute(['a' => $attemptId, 'q' => $q['id'], 'g' => $given, 'c' => (int) $correct]);
            }

            $total = count($questions);
            $accuracy = $total > 0 ? round($score / $total * 100, 2) : 0;
            $pdo->prepare(
                'UPDATE quiz_attempts SET score = :s, total = :t, accuracy = :acc, time_taken_seconds = :tt, finished_at = NOW()
                 WHERE id = :id'
            )->execute(['s' => $score, 't' => $total, 'acc' => $accuracy, 'tt' => $timeTaken, 'id' => $attemptId]);

            $pdo->commit();
            return true;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * @return array{0: ?string, 1: bool} [spremljeni odgovor kao JSON, je li točno]
     */
    public static function grade(array $question, mixed $raw): array
    {
        $correctIds = [];
        $correctTexts = [];
        $validIds = [];
        foreach ($question['answers'] as $a) {
            $validIds[] = (int) $a['id'];
            if ((int) $a['is_correct']) {
                $correctIds[] = (int) $a['id'];
                $correctTexts[] = self::normalize($a['answer_text']);
            }
        }

        switch ($question['type']) {
            case 'fill_in':
                $text = is_string($raw) ? mb_substr(trim($raw), 0, 500) : '';
                if ($text === '') {
                    return [null, false];
                }
                return [json_encode(['text' => $text], JSON_UNESCAPED_UNICODE), in_array(self::normalize($text), $correctTexts, true)];

            case 'single_choice':
                $id = is_string($raw) && ctype_digit($raw) ? (int) $raw : 0;
                if (!in_array($id, $validIds, true)) {
                    return [null, false];   // nije odgovoreno ili je poslan id tuđeg odgovora
                }
                return [json_encode(['ids' => [$id]]), in_array($id, $correctIds, true)];

            case 'multiple_choice':
                $ids = [];
                foreach (is_array($raw) ? $raw : [] as $v) {
                    if (is_string($v) && ctype_digit($v) && in_array((int) $v, $validIds, true)) {
                        $ids[] = (int) $v;
                    }
                }
                $ids = array_values(array_unique($ids));
                if ($ids === []) {
                    return [null, false];
                }
                sort($ids);
                $expected = $correctIds;
                sort($expected);
                return [json_encode(['ids' => $ids]), $ids === $expected];
        }
        return [null, false];
    }

    /** Usporedba bez razlike velikih/malih slova i suvišnih razmaka. */
    private static function normalize(string $s): string
    {
        return mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($s)), 'UTF-8');
    }

    /** Predani odgovori pokušaja, po question_id. */
    public static function answers(int $attemptId): array
    {
        $stmt = Database::pdo()->prepare('SELECT question_id, given_answer, is_correct FROM attempt_answers WHERE attempt_id = :id');
        $stmt->execute(['id' => $attemptId]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $row['given'] = $row['given_answer'] !== null ? json_decode($row['given_answer'], true) : null;
            $out[(int) $row['question_id']] = $row;
        }
        return $out;
    }

    /**
     * Rang lista: najbolji završeni pokušaj svakog korisnika
     * (veća točnost, pa kraće vrijeme, pa raniji pokušaj).
     */
    public static function leaderboard(int $quizId, int $limit = 10): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT username, score, total, accuracy, time_taken_seconds, finished_at FROM (
                SELECT u.username, a.score, a.total, a.accuracy, a.time_taken_seconds, a.finished_at,
                       ROW_NUMBER() OVER (PARTITION BY a.user_id
                                          ORDER BY a.accuracy DESC, a.time_taken_seconds ASC, a.id ASC) AS rn
                FROM quiz_attempts a JOIN users u ON u.id = a.user_id
                WHERE a.quiz_id = :q AND a.finished_at IS NOT NULL AND u.is_active = 1
             ) best
             WHERE rn = 1
             ORDER BY accuracy DESC, time_taken_seconds ASC, finished_at ASC
             LIMIT :lim'
        );
        $stmt->bindValue(':q', $quizId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** Najbolji završeni pokušaj korisnika za kviz (za izazove) ili null. */
    public static function bestForUser(int $quizId, int $userId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM quiz_attempts WHERE quiz_id = :q AND user_id = :u AND finished_at IS NOT NULL
             ORDER BY accuracy DESC, time_taken_seconds ASC, id ASC LIMIT 1'
        );
        $stmt->execute(['q' => $quizId, 'u' => $userId]);
        return $stmt->fetch() ?: null;
    }

    /** Povijest završenih pokušaja korisnika (za profil). */
    public static function historyForUser(int $userId, int $limit = 20): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT a.id, a.quiz_id, a.score, a.total, a.accuracy, a.time_taken_seconds, a.finished_at, q.title
             FROM quiz_attempts a JOIN quizzes q ON q.id = a.quiz_id
             WHERE a.user_id = :u AND a.finished_at IS NOT NULL
             ORDER BY a.finished_at DESC LIMIT :lim'
        );
        $stmt->bindValue(':u', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @return array{attempts:int, avg_accuracy:float} */
    public static function statsForUser(int $userId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) AS attempts, COALESCE(AVG(accuracy), 0) AS avg_accuracy
             FROM quiz_attempts WHERE user_id = :u AND finished_at IS NOT NULL'
        );
        $stmt->execute(['u' => $userId]);
        $row = $stmt->fetch();
        return ['attempts' => (int) $row['attempts'], 'avg_accuracy' => round((float) $row['avg_accuracy'], 1)];
    }
}
