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

final class QuizController extends Controller
{
    private const PER_PAGE = 6;

    public function index(): void
    {
        $search = get('q');
        $catRaw = get('kategorija');
        $categoryId = ctype_digit($catRaw) && $catRaw !== '' ? (int) $catRaw : null;

        $sort = array_key_exists(get('sort'), Quiz::SORTS) ? get('sort') : 'najnoviji';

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
            'privateVisible' => $viewer !== null && $total !== Quiz::countPublished($search, $categoryId),
            'pageScripts' => [asset('js/quiz-list.js')],
        ]);
    }

    public function show(string $id): void
    {
        $quiz = Quiz::findDetail($this->id($id));
        if ($quiz === null) {
            $this->notFound();
        }

        if (!Quiz::canView($quiz, Auth::user())) {
            $this->notFound();
        }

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
            'alreadyDone'   => (bool) $quiz['single_attempt'] && $myBest !== null,
            'quiz'        => $quiz,
            'preview'     => $preview,
            'unavailable' => AttemptController::unavailableReason($quiz),
            'leaderboard' => $preview ? [] : Attempt::leaderboard((int) $quiz['id']),
            'friendship'  => Auth::check() && (int) $quiz['author_id'] !== Auth::id()
                ? (Friendship::between((int) Auth::id(), (int) $quiz['author_id']) ?? 'none')
                : false,
        ]);
    }
}
