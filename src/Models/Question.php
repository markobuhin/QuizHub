<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use Throwable;

final class Question
{
    /** Pitanja kviza s odgovorima (za CMS: i neodobrena). */
    public static function forQuiz(int $quizId): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT * FROM questions WHERE quiz_id = :id ORDER BY position, id');
        $stmt->execute(['id' => $quizId]);
        $questions = $stmt->fetchAll();
        if ($questions === []) {
            return [];
        }

        $ids = array_column($questions, 'id');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT * FROM answers WHERE question_id IN ($in) ORDER BY id");
        $stmt->execute($ids);
        $byQuestion = [];
        foreach ($stmt->fetchAll() as $answer) {
            $byQuestion[$answer['question_id']][] = $answer;
        }
        foreach ($questions as &$q) {
            $q['answers'] = $byQuestion[$q['id']] ?? [];
        }
        return $questions;
    }

    /** Samo odobrena pitanja: jedino ona se prikazuju pri rješavanju i boduju. */
    public static function approvedForQuiz(int $quizId): array
    {
        return array_values(array_filter(self::forQuiz($quizId), static fn (array $q): bool => (int) $q['approved'] === 1));
    }

    public static function find(int $id): ?array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT * FROM questions WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $q = $stmt->fetch();
        if (!$q) {
            return null;
        }
        $stmt = $pdo->prepare('SELECT * FROM answers WHERE question_id = :id ORDER BY id');
        $stmt->execute(['id' => $id]);
        $q['answers'] = $stmt->fetchAll();
        return $q;
    }

    /** @param list<array{text:string,correct:bool}> $answers */
    public static function create(int $quizId, string $type, string $text, array $answers, bool $approved): int
    {
        $pdo = Database::pdo();
        // Pitanje i njegovi odgovori moraju se spremiti zajedno. Ako je transakcija već otvorena
        // (npr. kviz i pitanja se spremaju zajedno), pitanje postaje dio nje.
        $own = !$pdo->inTransaction();
        if ($own) {
            $pdo->beginTransaction();
        }
        try {
            $stmt = $pdo->prepare('SELECT COALESCE(MAX(position), 0) + 1 FROM questions WHERE quiz_id = :id');
            $stmt->execute(['id' => $quizId]);
            $position = (int) $stmt->fetchColumn();

            $pdo->prepare('INSERT INTO questions (quiz_id, type, question_text, position, approved)
                           VALUES (:quiz, :type, :text, :pos, :approved)')
                ->execute(['quiz' => $quizId, 'type' => $type, 'text' => $text, 'pos' => $position, 'approved' => (int) $approved]);
            $id = (int) $pdo->lastInsertId();

            self::insertAnswers($id, $answers);
            if ($own) {
                $pdo->commit();
            }
            return $id;
        } catch (Throwable $e) {
            if ($own) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Uvoz više pitanja odjednom (npr. iz vanjskog servisa) u jednoj transakciji.
     * Pitanje s tekstom koji već postoji u kvizu se preskače.
     * @param list<array{text:string, answers:list<array{text:string,correct:bool}>}> $items
     * @return int broj uvezenih pitanja
     */
    public static function createMany(int $quizId, string $type, array $items, bool $approved): int
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT question_text FROM questions WHERE quiz_id = :id');
            $stmt->execute(['id' => $quizId]);
            $existing = array_flip(array_map('mb_strtolower', $stmt->fetchAll(\PDO::FETCH_COLUMN)));

            $stmt = $pdo->prepare('SELECT COALESCE(MAX(position), 0) FROM questions WHERE quiz_id = :id');
            $stmt->execute(['id' => $quizId]);
            $position = (int) $stmt->fetchColumn();

            $insert = $pdo->prepare('INSERT INTO questions (quiz_id, type, question_text, position, approved)
                                     VALUES (:quiz, :type, :text, :pos, :approved)');
            $count = 0;
            foreach ($items as $item) {
                if (isset($existing[mb_strtolower($item['text'])])) {
                    continue;
                }
                $insert->execute(['quiz' => $quizId, 'type' => $type, 'text' => $item['text'],
                                  'pos' => ++$position, 'approved' => (int) $approved]);
                self::insertAnswers((int) $pdo->lastInsertId(), $item['answers']);
                $existing[mb_strtolower($item['text'])] = true;
                $count++;
            }
            $pdo->commit();
            return $count;
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    public static function update(int $id, string $type, string $text, array $answers, bool $approved): void
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE questions SET type = :type, question_text = :text, approved = :approved WHERE id = :id')
                ->execute(['type' => $type, 'text' => $text, 'approved' => (int) $approved, 'id' => $id]);
            $pdo->prepare('DELETE FROM answers WHERE question_id = :id')->execute(['id' => $id]);
            self::insertAnswers($id, $answers);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    private static function insertAnswers(int $questionId, array $answers): void
    {
        $stmt = Database::pdo()->prepare('INSERT INTO answers (question_id, answer_text, is_correct) VALUES (:q, :t, :c)');
        foreach ($answers as $answer) {
            $stmt->execute(['q' => $questionId, 't' => $answer['text'], 'c' => (int) $answer['correct']]);
        }
    }

    public static function setApproved(int $id, bool $approved): void
    {
        Database::pdo()->prepare('UPDATE questions SET approved = :a WHERE id = :id')
            ->execute(['a' => (int) $approved, 'id' => $id]);
    }

    public static function approveAll(int $quizId): void
    {
        Database::pdo()->prepare('UPDATE questions SET approved = 1 WHERE quiz_id = :id')->execute(['id' => $quizId]);
    }

    /**
     * Odobrava odabrana pitanja, ali samo ona koja pripadaju tom kvizu (tuđi ID-jevi se ignoriraju).
     * @param int[] $ids
     * @return int broj pitanja koja su stvarno odobrena (već odobrena se ne broje)
     */
    public static function approveMany(int $quizId, array $ids): int
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $id) => $id > 0)));
        if ($ids === []) {
            return 0;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = Database::pdo()->prepare("UPDATE questions SET approved = 1 WHERE quiz_id = ? AND id IN ($in)");
        $stmt->execute([$quizId, ...$ids]);
        return $stmt->rowCount();
    }

    /** @return int[] ID-jevi odobrenih pitanja kviza (za osvježavanje stranice bez ponovnog učitavanja) */
    public static function approvedIds(int $quizId): array
    {
        $stmt = Database::pdo()->prepare('SELECT id FROM questions WHERE quiz_id = :id AND approved = 1');
        $stmt->execute(['id' => $quizId]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public static function delete(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM questions WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return array{total:int,approved:int} */
    public static function counts(int $quizId): array
    {
        $stmt = Database::pdo()->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(approved), 0) AS approved FROM questions WHERE quiz_id = :id');
        $stmt->execute(['id' => $quizId]);
        $row = $stmt->fetch();
        return ['total' => (int) $row['total'], 'approved' => (int) $row['approved']];
    }
}
