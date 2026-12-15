<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\Quiz;
use App\Models\User;
use Throwable;

/**
 * Automatska novost "Kviz dana".
 *
 * U tablici announcements uvijek postoji najviše jedna takva novost (stupac daily_day = datum).
 * Kad se promijeni dan ili administrator promijeni današnji kviz dana, stara se briše
 * (zajedno s oznakama "pročitano" u announcement_reads, ON DELETE CASCADE) i nastaje nova,
 * pa se korisnicima ponovno pojavljuje kao nepročitana u zvoncu.
 *
 * Nema crona: sync() se poziva pri prikazu stranica (zvonce, Novosti, početna) i nakon
 * promjene rasporeda u administraciji. Kad je sve ažurno, to je jedan SELECT.
 */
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
                return;   // sve je ažurno
            }

            // Makni zastarjele (jučerašnje ili s promijenjenim kvizom).
            $pdo->prepare('DELETE FROM announcements WHERE daily_day IS NOT NULL AND id <> :keep')
                ->execute(['keep' => $current['id'] ?? 0]);

            if ($current !== null || $daily === null) {
                return;
            }
            $authorId = self::authorId($today);
            if ($authorId === null) {
                return;   // nema aktivnog administratora kao autora
            }
            $text = self::text($daily, $today);
            // INSERT IGNORE: ako dva zahtjeva istodobno stignu ovdje, UNIQUE(daily_day) propušta samo jedan.
            $pdo->prepare(
                "INSERT IGNORE INTO announcements (author_id, quiz_id, category_id, title, content, status, published_at, daily_day)
                 VALUES (:a, :q, :c, :t, :body, 'published', NOW(), :d)"
            )->execute([
                'a' => $authorId, 'q' => (int) $daily['id'], 'c' => $daily['category_id'] ?? null,
                't' => $text['title'], 'body' => $text['content'], 'd' => $today,
            ]);
        } catch (Throwable $e) {
            // Novost je dodatak: greška ovdje ne smije srušiti stranicu.
            error_log('DailyAnnouncement::sync: ' . $e->getMessage());
        }
    }

    /**
     * Naslov i sadržaj novosti (čista funkcija, pokrivena testom).
     * @param array{title:string, summary?:string, category?:string} $quiz
     * @return array{title:string, content:string}
     */
    public static function text(array $quiz, string $day): array
    {
        $esc = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $date = date('d.m.Y.', (int) strtotime($day));
        $title = mb_substr("Kviz dana $date: {$quiz['title']}", 0, 150);

        $content = '<p>Današnji kviz dana je <strong>' . $esc($quiz['title']) . '</strong>'
            . (!empty($quiz['category']) ? ' (' . $esc($quiz['category']) . ')' : '') . '.</p>';
        if (!empty($quiz['summary'])) {
            $content .= '<p>' . $esc($quiz['summary']) . '</p>';
        }
        $content .= '<p>Riješi ga danas i usporedi se s ostalima na rang listi. Sutra te čeka novi kviz dana.</p>';
        return ['title' => $title, 'content' => $content];
    }

    /** Autor: administrator koji je postavio današnji kviz, inače prvi aktivni administrator. */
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
