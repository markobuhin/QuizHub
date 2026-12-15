<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Paginator;
use App\Core\View;
use App\Models\Attempt;
use App\Models\Category;
use App\Models\Friendship;
use App\Models\Quiz;
use App\Models\Rating;

/** Javni dio: popis kvizova (pretraga, filtriranje, straničenje) i detalj kviza. */
final class QuizController extends Controller
{
    private const PER_PAGE = 6;

    public function index(): void
    {
        $search = get('q');
        $catRaw = get('kategorija');
        $categoryId = ctype_digit($catRaw) && $catRaw !== '' ? (int) $catRaw : null;

        $sort = array_key_exists(get('sort'), Quiz::SORTS) ? get('sort') : 'najnoviji';

        // "Prijatelji prvo" (samo za prijavljene): kvizovi prijatelja na vrhu, zatim ostali, svi po odabranom sortiranju.
        $friendsFirst = Auth::check() && get('prijatelji') === '1';
        $friendIds = $friendsFirst ? Friendship::friendIds((int) Auth::id()) : [];

        $viewer = Auth::user();
        $total = Quiz::countPublished($search, $categoryId, $viewer);
        $pager = Paginator::make($total, self::PER_PAGE);
        $quizzes = Quiz::searchPublished($search, $categoryId, self::PER_PAGE, $pager['offset'], $sort, $friendIds, $viewer);
        foreach ($quizzes as &$quiz) {
            $quiz['by_friend'] = in_array((int) $quiz['author_id'], $friendIds, true);
        }
        unset($quiz);

        View::render('quizzes/index', [
            'title'      => 'Kvizovi',
            'quizzes'    => $quizzes,
            'categories' => Category::all(),
            'q'          => $search,
            'categoryId' => $categoryId,
            'sort'       => $sort,
            'friendsFirst' => $friendsFirst,
            'hasFriends'   => $friendIds !== [],
            'pager'      => $pager,
            // Korisnik vidi i kvizove samo za prijatelje, a javni API (bez sesije) ih ne vraća:
            // tada pretragu i straničenje radi poslužitelj, ne JavaScript.
            'privateVisible' => $viewer !== null && $total !== Quiz::countPublished($search, $categoryId),
            // Pretraga, filtriranje i straničenje u pregledniku idu preko vlastitog API-ja.
            'pageScripts' => [asset('js/quiz-list.js')],
        ]);
    }

    public function show(string $id): void
    {
        $quiz = Quiz::findDetail($this->id($id));
        if ($quiz === null) {
            $this->notFound();
        }

        // Kviz "samo za prijatelje": ostali dobiju 404 (ne otkriva se ni da kviz postoji).
        if (!Quiz::canView($quiz, Auth::user())) {
            $this->notFound();
        }

        // Nacrti i povučeni kvizovi nisu javni: vidi ih samo autor i administrator.
        $preview = false;
        if ($quiz['status'] !== 'published') {
            if (!Auth::check() || !$this->canManage($quiz)) {
                $this->notFound();
            }
            $preview = true;
        }

        $userId = Auth::check() ? (int) Auth::id() : null;
        $myBest = $userId !== null && !$preview ? Attempt::bestForUser((int) $quiz['id'], $userId) : null;

        View::render('quizzes/show', [
            'title'         => $quiz['title'],
            'ratingSummary' => Rating::summary((int) $quiz['id']),
            'ratings'       => $preview ? [] : Rating::forQuiz((int) $quiz['id']),
            'myRating'      => $userId !== null ? Rating::forUser((int) $quiz['id'], $userId) : null,
            'canRate'       => $myBest !== null,
            'myBest'        => $myBest,
            // Kviz s jednim pokušajem koji je korisnik već riješio: umjesto gumba prikazuje se rezultat.
            'alreadyDone'   => (bool) $quiz['single_attempt'] && $myBest !== null,
            // Prijatelji koje se može izazvati (samo ako je korisnik kviz već riješio).
            'challengeFriends' => $myBest !== null ? array_values(array_filter(Friendship::friends($userId),
                static fn (array $f): bool => Quiz::canView($quiz, ['id' => $f['user_id'], 'role' => $f['role']]))) : [],
            'quiz'        => $quiz,
            'preview'     => $preview,
            'unavailable' => AttemptController::unavailableReason($quiz),
            'leaderboard' => $preview ? [] : Attempt::leaderboard((int) $quiz['id']),
            // Stanje prijateljstva s autorom: false = gumb se ne prikazuje (neprijavljen ili vlastiti kviz).
            'friendship'  => Auth::check() && (int) $quiz['author_id'] !== Auth::id()
                ? (\App\Models\Friendship::between((int) Auth::id(), (int) $quiz['author_id']) ?? 'none')
                : false,
        ]);
    }
}
