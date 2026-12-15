<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Models\Attempt;
use App\Models\Quiz;
use App\Models\Rating;

/** Ocjenjivanje i komentiranje kvizova. Ocijeniti smije samo korisnik koji je kviz riješio. */
final class RatingController extends Controller
{
    public const COMMENT_MAX = 1000;

    public function save(string $id): void
    {
        Auth::requireLogin();
        $quiz = Quiz::find($this->id($id));
        if ($quiz === null || $quiz['status'] !== 'published' || !Quiz::canView($quiz, Auth::user())) {
            $this->notFound();
        }
        $back = '/kvizovi/' . $quiz['id'] . '#ocjene';
        $userId = (int) Auth::id();

        if (!self::canRate((int) $quiz['id'], $userId)) {
            $this->back('error', 'Kviz možete ocijeniti tek kad ga riješite.', $back);
        }

        $rating = post('rating');
        if (!in_array($rating, ['1', '2', '3', '4', '5'], true)) {
            $this->back('error', 'Odaberite ocjenu od 1 do 5.', $back);
        }
        $comment = str_replace("\r\n", "\n", post('comment'));
        if (mb_strlen($comment) > self::COMMENT_MAX) {
            $this->back('error', 'Komentar može imati najviše ' . self::COMMENT_MAX . ' znakova.', $back);
        }

        $existing = Rating::forUser((int) $quiz['id'], $userId);
        Rating::save((int) $quiz['id'], $userId, (int) $rating, $comment === '' ? null : $comment);
        $this->back('success', $existing ? 'Ocjena je izmijenjena.' : 'Hvala na ocjeni!', $back);
    }

    /** Vlastitu ocjenu briše korisnik, a bilo koju administrator (moderiranje komentara). */
    public function destroy(string $id): void
    {
        Auth::requireLogin();
        $rating = Rating::find($this->id($id));
        if ($rating === null) {
            $this->notFound();
        }
        if ((int) $rating['user_id'] !== Auth::id() && !Auth::hasRole('admin')) {
            $this->forbidden();
        }
        Rating::delete((int) $rating['id']);
        $this->back('success', 'Ocjena je obrisana.', '/kvizovi/' . $rating['quiz_id'] . '#ocjene');
    }

    public static function canRate(int $quizId, int $userId): bool
    {
        return Attempt::bestForUser($quizId, $userId) !== null;
    }
}
