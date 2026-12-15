<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class Quiz
{
    private const CARD_SELECT = 'SELECT q.id, q.author_id, q.title, q.summary, q.image_path, q.published_at, q.friends_only,
            q.category_id, c.name AS category, u.username AS author,
            (SELECT COUNT(*) FROM questions x WHERE x.quiz_id = q.id AND x.approved = 1) AS question_count,
            (SELECT ROUND(AVG(r.rating), 1) FROM quiz_ratings r WHERE r.quiz_id = q.id) AS avg_rating,
            (SELECT COUNT(*) FROM quiz_ratings r WHERE r.quiz_id = q.id) AS rating_count,
            (SELECT COUNT(*) FROM quiz_attempts t WHERE t.quiz_id = q.id AND t.finished_at IS NOT NULL) AS attempt_count
        FROM quizzes q
        JOIN categories c ON c.id = q.category_id
        JOIN users u ON u.id = q.author_id';

    /** Dopuštena sortiranja javnog popisa (ključ iz URL-a => ORDER BY). */
    public const SORTS = [
        'najnoviji' => 'q.published_at DESC, q.id DESC',
        'ocjena'    => 'avg_rating IS NULL, avg_rating DESC, rating_count DESC, q.id DESC',
        'popularni' => 'attempt_count DESC, q.published_at DESC, q.id DESC',
    ];

    // ---------- javni dio (samo objavljeni kvizovi) ----------

    /**
     * Tko smije vidjeti objavljeni kviz: javni kviz svi, a kviz "samo za prijatelje" samo autor,
     * prihvaćeni prijatelji autora i administrator. Isto pravilo u SQL-u (popisi) i u PHP-u (canView).
     */
    private static function visibleSql(?array $viewer, array &$params): string
    {
        if ($viewer === null) {
            return 'q.friends_only = 0';
        }
        if (($viewer['role'] ?? null) === 'admin') {
            return '1 = 1';
        }
        $params['vis1'] = $params['vis2'] = $params['vis3'] = (int) $viewer['id'];
        return "(q.friends_only = 0 OR q.author_id = :vis1 OR EXISTS (
                    SELECT 1 FROM friendships fv WHERE fv.status = 'accepted'
                      AND ((fv.requester_id = q.author_id AND fv.addressee_id = :vis2)
                        OR (fv.addressee_id = q.author_id AND fv.requester_id = :vis3))))";
    }

    /** Smije li korisnik (null = neprijavljeni posjetitelj) vidjeti kviz s obzirom na opciju "samo za prijatelje". */
    public static function canView(array $quiz, ?array $viewer): bool
    {
        if (empty($quiz['friends_only'])) {
            return true;
        }
        if ($viewer === null) {
            return false;
        }
        if (($viewer['role'] ?? null) === 'admin' || (int) $viewer['id'] === (int) $quiz['author_id']) {
            return true;
        }
        $f = Friendship::between((int) $viewer['id'], (int) $quiz['author_id']);
        return $f !== null && $f['status'] === 'accepted';
    }

    /** Svaka ključna riječ mora se pojaviti u naslovu, sažetku, ključnim riječima, sadržaju ili nazivu kategorije. */
    private static function publishedWhere(string $search, ?int $categoryId, ?array $viewer = null): array
    {
        $params = [];
        $where = ["q.status = 'published'", self::visibleSql($viewer, $params)];

        $words = array_slice(preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5);
        foreach ($words as $i => $word) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $word) . '%';
            $where[] = "(q.title LIKE :w{$i}a OR q.summary LIKE :w{$i}b OR q.keywords LIKE :w{$i}c OR q.content LIKE :w{$i}d
                         OR c.name LIKE :w{$i}e)";
            foreach (['a', 'b', 'c', 'd', 'e'] as $suffix) {
                $params["w{$i}{$suffix}"] = $like;
            }
        }
        if ($categoryId !== null) {
            $where[] = 'q.category_id = :cat';
            $params['cat'] = $categoryId;
        }
        return [implode(' AND ', $where), $params];
    }

    /** $viewer = prijavljeni korisnik (null = samo javni kvizovi). */
    public static function countPublished(string $search, ?int $categoryId, ?array $viewer = null): int
    {
        [$where, $params] = self::publishedWhere($search, $categoryId, $viewer);
        $stmt = Database::pdo()->prepare("SELECT COUNT(*) FROM quizzes q JOIN categories c ON c.id = q.category_id WHERE $where");
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @param list<int> $friendsFirst ID-jevi prijatelja: njihovi kvizovi idu na vrh; unutar obje skupine vrijedi odabrano sortiranje
     */
    public static function searchPublished(string $search, ?int $categoryId, int $limit, int $offset, string $sort = 'najnoviji',
                                           array $friendsFirst = [], ?array $viewer = null): array
    {
        [$where, $params] = self::publishedWhere($search, $categoryId, $viewer);
        $order = self::SORTS[$sort] ?? self::SORTS['najnoviji'];   // samo vrijednosti s popisa, nikad unos korisnika
        if ($friendsFirst !== []) {
            // ID-jevi dolaze iz baze i pretvaraju se u cijele brojeve, pa ih je sigurno umetnuti u IN (...).
            $ids = implode(',', array_map('intval', $friendsFirst));
            $order = "(q.author_id IN ($ids)) DESC, $order";
        }
        $stmt = Database::pdo()->prepare(
            self::CARD_SELECT . " WHERE $where ORDER BY $order LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public static function latestPublished(int $limit, ?array $viewer = null): array
    {
        return self::searchPublished('', null, $limit, 0, 'najnoviji', [], $viewer);
    }

    /**
     * Kviz dana za zadani datum (Y-m-d). Prednost ima kviz koji je administrator postavio za taj datum (daily_quizzes).
     * Ako ga nema, kviz se bira automatski među objavljenim i trenutno dostupnim kvizovima:
     * redni broj dana % broj kvizova, pa se izbor mijenja u ponoć i redom prolazi kroz sve kvizove.
     */
    public static function dailyFor(string $date): ?array
    {
        $pdo = Database::pdo();
        $available = "q.status = 'published' AND q.friends_only = 0
            AND (q.available_from IS NULL OR q.available_from <= NOW())
            AND (q.available_until IS NULL OR q.available_until > NOW())";

        // Kviz koji je administrator postavio za taj dan (ako je i dalje objavljen i dostupan).
        $stmt = $pdo->prepare(self::CARD_SELECT . " WHERE $available AND q.id = (SELECT quiz_id FROM daily_quizzes WHERE day = :d)");
        $stmt->execute(['d' => $date]);
        $manual = $stmt->fetch();
        if ($manual) {
            return $manual + ['daily_auto' => false];
        }
        $count = (int) $pdo->query("SELECT COUNT(*) FROM quizzes q WHERE $available")->fetchColumn();
        if ($count === 0) {
            return null;
        }
        $dayNumber = intdiv((int) strtotime($date . ' 00:00:00 UTC'), 86400);
        $stmt = $pdo->prepare(self::CARD_SELECT . " WHERE $available ORDER BY q.id LIMIT 1 OFFSET :o");
        $stmt->bindValue(':o', $dayNumber % $count, PDO::PARAM_INT);
        $stmt->execute();
        $auto = $stmt->fetch();
        return $auto ? $auto + ['daily_auto' => true] : null;
    }

    /** Detalj kviza (bilo kojeg statusa; provjeru statusa i ovlasti radi kontroler). */
    public static function findDetail(int $id): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT q.*, c.name AS category, u.username AS author,
                    (SELECT COUNT(*) FROM questions x WHERE x.quiz_id = q.id AND x.approved = 1) AS question_count
             FROM quizzes q
             JOIN categories c ON c.id = q.category_id
             JOIN users u ON u.id = q.author_id
             WHERE q.id = :id'
        );
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    // ---------- CMS ----------

    public static function find(int $id): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM quizzes WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return $stmt->fetch() ?: null;
    }

    /** Statusi po kojima se može filtrirati popis u CMS-u. */
    public const STATUSES = ['draft', 'published', 'withdrawn'];

    /**
     * Uvjet za popis u CMS-u: kreator vidi samo svoje kvizove ($authorId), administrator sve (null).
     * Pretraga: svaka riječ u naslovu, sažetku, ključnim riječima, kategoriji ili imenu autora; filtar po statusu.
     */
    private static function managementWhere(?int $authorId, string $search, ?string $status): array
    {
        $where = [];
        $params = [];
        if ($authorId !== null) {
            $where[] = 'q.author_id = :author';
            $params['author'] = $authorId;
        }
        if ($status !== null && in_array($status, self::STATUSES, true)) {
            $where[] = 'q.status = :status';
            $params['status'] = $status;
        }
        $words = array_slice(preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 5);
        foreach ($words as $i => $word) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $word) . '%';
            $where[] = "(q.title LIKE :m{$i}a OR q.summary LIKE :m{$i}b OR q.keywords LIKE :m{$i}c
                         OR c.name LIKE :m{$i}d OR u.username LIKE :m{$i}e)";
            foreach (['a', 'b', 'c', 'd', 'e'] as $suffix) {
                $params["m{$i}{$suffix}"] = $like;
            }
        }
        return [$where === [] ? '1 = 1' : implode(' AND ', $where), $params];
    }

    public static function countForManagement(?int $authorId, string $search = '', ?string $status = null): int
    {
        [$where, $params] = self::managementWhere($authorId, $search, $status);
        $stmt = Database::pdo()->prepare(
            "SELECT COUNT(*) FROM quizzes q
             JOIN categories c ON c.id = q.category_id
             JOIN users u ON u.id = q.author_id
             WHERE $where"
        );
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public static function listForManagement(?int $authorId, int $limit, int $offset, string $search = '', ?string $status = null): array
    {
        [$where, $params] = self::managementWhere($authorId, $search, $status);
        $stmt = Database::pdo()->prepare(
            "SELECT q.id, q.title, q.status, q.friends_only, q.updated_at, q.author_id, c.name AS category, u.username AS author,
                    (SELECT COUNT(*) FROM questions x WHERE x.quiz_id = q.id) AS total_questions,
                    (SELECT COUNT(*) FROM questions x WHERE x.quiz_id = q.id AND x.approved = 1) AS approved_questions
             FROM quizzes q
             JOIN categories c ON c.id = q.category_id
             JOIN users u ON u.id = q.author_id
             WHERE $where
             ORDER BY q.updated_at DESC, q.id DESC LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $key => $value) {
            $stmt->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @param array<string,mixed> $d title, category_id, summary, content, keywords, image_path, available_from, available_until, time_limit_seconds */
    public static function create(int $authorId, array $d): int
    {
        $pdo = Database::pdo();
        $pdo->prepare(
            'INSERT INTO quizzes (author_id, category_id, title, summary, content, keywords, image_path,
                                  available_from, available_until, time_limit_seconds, single_attempt, friends_only)
             VALUES (:author_id, :category_id, :title, :summary, :content, :keywords, :image_path,
                     :available_from, :available_until, :time_limit_seconds, :single_attempt, :friends_only)'
        )->execute(['author_id' => $authorId] + self::fields($d));
        return (int) $pdo->lastInsertId();
    }

    public static function update(int $id, array $d): void
    {
        Database::pdo()->prepare(
            'UPDATE quizzes SET category_id = :category_id, title = :title, summary = :summary, content = :content,
                    keywords = :keywords, image_path = :image_path,
                    available_from = :available_from, available_until = :available_until,
                    time_limit_seconds = :time_limit_seconds, single_attempt = :single_attempt,
                    friends_only = :friends_only
             WHERE id = :id'
        )->execute(['id' => $id] + self::fields($d));
    }

    private static function fields(array $d): array
    {
        return [
            'category_id'        => $d['category_id'],
            'title'              => $d['title'],
            'summary'            => $d['summary'],
            'content'            => $d['content'],
            'keywords'           => $d['keywords'],
            'image_path'         => $d['image_path'],
            'available_from'     => $d['available_from'],
            'available_until'    => $d['available_until'],
            'time_limit_seconds' => $d['time_limit_seconds'],
            // Neobavezno: kviz se može riješiti samo jednom (zadano isključeno, npr. kod stvaranja preko API-ja).
            'single_attempt'     => empty($d['single_attempt']) ? 0 : 1,
            // Neobavezno: kviz vide samo autor, njegovi prijatelji i administrator (zadano: svi).
            'friends_only'       => empty($d['friends_only']) ? 0 : 1,
        ];
    }

    public static function setStatus(int $id, string $status): void
    {
        Database::pdo()->prepare(
            "UPDATE quizzes SET status = :s,
                    published_at = IF(:s2 = 'published', COALESCE(published_at, NOW()), published_at)
             WHERE id = :id"
        )->execute(['s' => $status, 's2' => $status, 'id' => $id]);
    }

    public static function delete(int $id): void
    {
        Database::pdo()->prepare('DELETE FROM quizzes WHERE id = :id')->execute(['id' => $id]);
    }
}
