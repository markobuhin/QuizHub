<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Announcement;
use App\Models\Quiz;
use Throwable;

/**
 * Automatska novost "Novi kviz: ..." kad ADMINISTRATOR prvi put objavi kviz (u CMS-u ili preko API-ja).
 * Kad objavi kreator, novost ne nastaje (inače bi Novosti bile pune kvizova); njegovi prijatelji
 * i dalje dobivaju osobnu obavijest u zvoncu (Notifier::quizPublished).
 */
final class QuizAnnouncement
{
    /** @param array $publisher korisnik koji objavljuje (treba 'id' i 'role') */
    public static function onFirstPublish(int $quizId, array $publisher): void
    {
        if (($publisher['role'] ?? null) !== 'admin') {
            return;
        }
        try {
            $quiz = Quiz::findDetail($quizId);
            if ($quiz === null || $quiz['friends_only']) {   // novosti vide svi, a ovaj kviz samo prijatelji
                return;
            }
            $text = self::text($quiz);
            $id = Announcement::create((int) $publisher['id'], $text['title'], $text['content'], $quizId, (int) $quiz['category_id']);
            Announcement::setStatus($id, 'published');
        } catch (Throwable $e) {
            // Objava kviza je uspjela; novost je dodatak i ne smije je poništiti.
            error_log('QuizAnnouncement: ' . $e->getMessage());
        }
    }

    /**
     * Naslov i sadržaj novosti (čista funkcija, pokrivena testom).
     * @param array{title:string, summary?:string, category?:string} $quiz
     * @return array{title:string, content:string}
     */
    public static function text(array $quiz): array
    {
        $esc = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $content = '<p>Objavljen je novi kviz <strong>' . $esc($quiz['title']) . '</strong>'
            . (!empty($quiz['category']) ? ' (' . $esc($quiz['category']) . ')' : '') . '.</p>';
        if (!empty($quiz['summary'])) {
            $content .= '<p>' . $esc($quiz['summary']) . '</p>';
        }
        $content .= '<p>Riješi ga i usporedi se s ostalima na rang listi.</p>';
        return ['title' => mb_substr("Novi kviz: {$quiz['title']}", 0, 150), 'content' => $content];
    }
}
