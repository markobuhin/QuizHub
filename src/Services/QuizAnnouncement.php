<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Announcement;
use App\Models\Quiz;
use Throwable;

final class QuizAnnouncement
{
    public static function onFirstPublish(int $quizId, array $publisher): void
    {
        if (($publisher['role'] ?? null) !== 'admin') {
            return;
        }
        try {
            $quiz = Quiz::findDetail($quizId);
            if ($quiz === null || $quiz['friends_only']) {
                return;
            }
            $text = self::text($quiz);
            $id = Announcement::create((int) $publisher['id'], $text['title'], $text['content'], $quizId, (int) $quiz['category_id']);
            Announcement::setStatus($id, 'published');
        } catch (Throwable $e) {
            error_log('QuizAnnouncement: ' . $e->getMessage());
        }
    }

    public static function text(array $quiz): array
    {
        return [
            'title'   => mb_substr("Novi kviz: {$quiz['title']}", 0, 150),
            'content' => self::html($quiz, 'Objavljen je novi kviz', 'Riješi ga i usporedi se s ostalima na rang listi.'),
        ];
    }

    public static function html(array $quiz, string $intro, string $ending): string
    {
        $esc = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $content = '<p>' . $intro . ' <strong>' . $esc($quiz['title']) . '</strong>'
            . (!empty($quiz['category']) ? ' (' . $esc($quiz['category']) . ')' : '') . '.</p>';
        if (!empty($quiz['summary'])) {
            $content .= '<p>' . $esc($quiz['summary']) . '</p>';
        }
        return $content . '<p>' . $ending . '</p>';
    }
}
