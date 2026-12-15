<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Flash;
use App\Core\View;
use App\Models\Attempt;
use App\Models\Challenge;
use App\Models\Question;
use App\Models\Quiz;
use App\Services\Notifier;

/** Rješavanje kviza: pokretanje pokušaja, predaja odgovora, rezultat. */
final class AttemptController extends Controller
{
    public const SINGLE_ATTEMPT_DONE = 'Ovaj kviz se može riješiti samo jednom, a vi ste ga već riješili.';

    /** Razlog zbog kojeg se kviz trenutno ne može rješavati, ili null ako može. */
    public static function unavailableReason(array $quiz): ?string
    {
        if ($quiz['status'] !== 'published') {
            return 'Kviz nije objavljen.';
        }
        $now = time();
        if (!empty($quiz['available_from']) && strtotime($quiz['available_from']) > $now) {
            return 'Kviz se može rješavati od ' . fmt_date($quiz['available_from'], 'd.m.Y. H:i') . '.';
        }
        if (!empty($quiz['available_until']) && strtotime($quiz['available_until']) < $now) {
            return 'Rok za rješavanje ovog kviza je istekao.';
        }
        if ((int) $quiz['question_count'] === 0) {
            return 'Kviz još nema odobrenih pitanja.';
        }
        return null;
    }

    public function start(string $id): void
    {
        Auth::requireLogin();
        $quiz = Quiz::findDetail($this->id($id));
        // Kviz "samo za prijatelje" za ostale ne postoji (404, ne otkriva se ni da postoji).
        if ($quiz === null || $quiz['status'] !== 'published' || !Quiz::canView($quiz, Auth::user())) {
            $this->notFound();
        }
        $reason = self::unavailableReason($quiz);
        if ($reason !== null) {
            $this->back('warning', $reason, '/kvizovi/' . $quiz['id']);
        }

        $userId = (int) Auth::id();
        $singleAttempt = (bool) $quiz['single_attempt'];

        // Kviz koji se može riješiti samo jednom: tko ga je već riješio, vidi samo svoj rezultat.
        if ($singleAttempt && ($done = Attempt::bestForUser((int) $quiz['id'], $userId)) !== null) {
            $this->back('warning', self::SINGLE_ATTEMPT_DONE, '/pokusaji/' . $done['id'] . '/rezultat');
        }

        $open = Attempt::findUnfinished((int) $quiz['id'], $userId);
        if ($open !== null) {
            $limit = (int) $quiz['time_limit_seconds'];
            $elapsed = Attempt::elapsedSeconds((int) $open['id']);
            if ($limit === 0 || $elapsed <= $limit + Attempt::GRACE_SECONDS) {
                Flash::add('warning', 'Nastavljate započeti pokušaj.');
                redirect('/pokusaji/' . $open['id']);
            }
            // Vrijeme starog pokušaja je isteklo: zaključaj ga bez bodova.
            Attempt::finish((int) $open['id'], Question::approvedForQuiz((int) $quiz['id']), [], $limit, true);
            // Kod kviza s jednim pokušajem taj se pokušaj računa i novi se ne otvara.
            if ($singleAttempt) {
                $this->back('warning', 'Vrijeme za vaš pokušaj je isteklo. ' . self::SINGLE_ATTEMPT_DONE,
                    '/pokusaji/' . $open['id'] . '/rezultat');
            }
        }

        $attemptId = Attempt::start((int) $quiz['id'], $userId);
        redirect('/pokusaji/' . $attemptId);
    }

    public function show(string $id): void
    {
        $attempt = $this->ownAttempt($id);
        if ($attempt['finished_at'] !== null) {
            redirect('/pokusaji/' . $attempt['id'] . '/rezultat');
        }

        $limit = (int) $attempt['time_limit_seconds'];
        $remaining = null;
        if ($limit > 0) {
            $remaining = max(0, $limit - Attempt::elapsedSeconds((int) $attempt['id']));
        }

        $questions = Question::approvedForQuiz((int) $attempt['quiz_id']);
        // Ispravnost odgovora nikad se ne šalje pregledniku prije predaje.
        foreach ($questions as &$q) {
            foreach ($q['answers'] as &$a) {
                unset($a['is_correct']);
            }
            unset($a);
        }
        unset($q);

        View::render('attempts/take', [
            'title'       => $attempt['quiz_title'],
            'attempt'     => $attempt,
            'questions'   => $questions,
            'remaining'   => $remaining,
            'pageScripts' => [asset('js/quiz-timer.js')],
        ]);
    }

    public function submit(string $id): void
    {
        $attempt = $this->ownAttempt($id);
        if ($attempt['finished_at'] !== null) {
            $this->back('warning', 'Ovaj pokušaj je već predan.', '/pokusaji/' . $attempt['id'] . '/rezultat');
        }

        $limit = (int) $attempt['time_limit_seconds'];
        $elapsed = Attempt::elapsedSeconds((int) $attempt['id']);
        $expired = $limit > 0 && $elapsed > $limit + Attempt::GRACE_SECONDS;
        $timeTaken = $limit > 0 ? min($elapsed, $limit) : $elapsed;

        $submitted = $_POST['q'] ?? [];
        if (!is_array($submitted)) {
            $submitted = [];
        }

        $questions = Question::approvedForQuiz((int) $attempt['quiz_id']);
        if (!Attempt::finish((int) $attempt['id'], $questions, $submitted, $timeTaken, $expired)) {
            $this->back('warning', 'Ovaj pokušaj je već predan.', '/pokusaji/' . $attempt['id'] . '/rezultat');
        }

        // Otvoreni izazovi za ovaj kviz zatvaraju se ovim pokušajem, a izazivač dobiva ishod.
        foreach (Challenge::completeWith((int) $attempt['quiz_id'], (int) $attempt['user_id'], (int) $attempt['id']) as $challengeId) {
            Notifier::challengeCompleted(Challenge::find($challengeId));
        }

        if ($expired) {
            Flash::add('error', 'Vrijeme je isteklo prije predaje pa odgovori nisu priznati.');
        } else {
            Flash::add('success', 'Kviz je predan.');
        }
        redirect('/pokusaji/' . $attempt['id'] . '/rezultat');
    }

    public function result(string $id): void
    {
        Auth::requireLogin();
        $attempt = Attempt::find($this->id($id));
        if ($attempt === null) {
            $this->notFound();
        }
        // Rezultat vidi vlasnik pokušaja i administrator.
        if ((int) $attempt['user_id'] !== Auth::id() && !Auth::hasRole('admin')) {
            $this->forbidden();
        }
        if ($attempt['finished_at'] === null) {
            redirect('/pokusaji/' . $attempt['id']);
        }

        // Prikazuju se pitanja koja su bila u pokušaju (i ako je kreator kasnije nešto promijenio).
        $answers = Attempt::answers((int) $attempt['id']);
        $questions = array_values(array_filter(
            Question::forQuiz((int) $attempt['quiz_id']),
            static fn (array $q): bool => isset($answers[(int) $q['id']])
        ));

        View::render('attempts/result', [
            'title'       => 'Rezultat: ' . $attempt['quiz_title'],
            'attempt'     => $attempt,
            'questions'   => $questions,
            'answers'     => $answers,
            'leaderboard' => Attempt::leaderboard((int) $attempt['quiz_id']),
            'challenges'  => Challenge::completedByAttempt((int) $attempt['id']),
        ]);
    }

    /** Pokušaj koji pripada prijavljenom korisniku (tuđi pokušaj je 403). */
    private function ownAttempt(string $rawId): array
    {
        Auth::requireLogin();
        $attempt = Attempt::find($this->id($rawId));
        if ($attempt === null) {
            $this->notFound();
        }
        if ((int) $attempt['user_id'] !== Auth::id()) {
            $this->forbidden();
        }
        return $attempt;
    }
}
