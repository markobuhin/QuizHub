<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Quiz;
use App\Models\User;
use Throwable;

final class DailyAnnouncement
{
    public static function sync(): void
    {
        try {
            $today = date('Y-m-d');
            $daily = Quiz::dailyFor($today);
            $pdo = Database::pdo();

            $stmt = $pdo->prepare('SELECT id, quiz_id, daily_day FROM announcements WHERE daily_day IS NOT NULL');
            $stmt->execute();
            $rows = $stmt->fetchAll();

            $current = null;
            foreach ($rows as $row) {
                if ($row['daily_day'] === $today && $daily !== null && (int) $row['quiz_id'] === (int) $daily['id']) {
                    $current = $row;
                }
            }
            if ($current !== null && count($rows) === 1) {
                return;
            }

            $pdo->prepare('DELETE FROM announcements WHERE daily_day IS NOT NULL AND id <> :keep')
                ->execute(['keep' => $current['id'] ?? 0]);

            if ($current !== null || $daily === null) {
                return;
            }
            $authorId = self::authorId($today);
            if ($authorId === null) {
                return;
            }
            $text = self::text($daily, $today);
            $pdo->prepare(
                "INSERT IGNORE INTO announcements (author_id, quiz_id, category_id, title, content, status, published_at, daily_day)
                 VALUES (:a, :q, :c, :t, :body, 'published', NOW(), :d)"
            )->execute([
                'a' => $authorId, 'q' => (int) $daily['id'], 'c' => $daily['category_id'] ?? null,
                't' => $text['title'], 'body' => $text['content'], 'd' => $today,
            ]);
        } catch (Throwable $e) {
            error_log('DailyAnnouncement::sync: ' . $e->getMessage());
        }
    }

    public static function text(array $quiz, string $day): array
    {
        $date = date('d.m.Y.', (int) strtotime($day));
        return [
            'title'   => mb_substr("Kviz dana $date: {$quiz['title']}", 0, 150),
            'content' => QuizAnnouncement::html($quiz, 'Današnji kviz dana je',
                'Riješi ga danas i usporedi se s ostalima na rang listi. Sutra te čeka novi kviz dana.'),
        ];
    }

    private static function authorId(string $day): ?int
    {
        $stmt = Database::pdo()->prepare(
            "SELECT d.chosen_by FROM daily_quizzes d JOIN users u ON u.id = d.chosen_by
             WHERE d.day = :d AND u.is_active = 1"
        );
        $stmt->execute(['d' => $day]);
        $chosen = $stmt->fetchColumn();
        if ($chosen) {
            return (int) $chosen;
        }
        $admins = User::activeAdminIds();
        return $admins[0] ?? null;
    }
}
