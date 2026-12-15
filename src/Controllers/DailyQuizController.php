<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\View;
use App\Models\DailyQuiz;
use App\Models\Quiz;
use App\Services\Notifier;

/**
 * Kviz dana: kreator predlaže svoj objavljeni kviz, administrator vodi raspored
 * (odobrava prijedloge za određeni datum ili sam postavlja bilo koji objavljeni kviz).
 */
final class DailyQuizController extends Controller
{
    private const ADMIN = '/admin/kviz-dana';
    private const DAYS = 14;
    public const NOTE_MAX = 255;

    /** POST /upravljanje/kvizovi/{id}/predlozi-kviz-dana (kreator za svoj kviz). */
    public function propose(string $id): void
    {
        $quiz = $this->manageableQuiz($id);
        $back = '/upravljanje/kvizovi/' . $quiz['id'] . '/uredi';

        if ($quiz['status'] !== 'published') {
            $this->back('error', 'Za kviz dana možete predložiti samo objavljeni kviz.', $back);
        }
        if ($quiz['friends_only']) {
            $this->back('error', 'Kviz vidljiv samo prijateljima ne može biti kviz dana (kviz dana vide svi).', $back);
        }
        if (DailyQuiz::hasPending((int) $quiz['id'])) {
            $this->back('warning', 'Prijedlog za ovaj kviz već čeka odluku administratora.', $back);
        }
        $note = post('note');
        if (mb_strlen($note) > self::NOTE_MAX) {
            $this->back('error', 'Napomena može imati najviše ' . self::NOTE_MAX . ' znakova.', $back);
        }

        DailyQuiz::propose((int) $quiz['id'], (int) Auth::id(), $note === '' ? null : $note);
        Notifier::dailyProposed(Auth::user(), $quiz);
        $this->back('success', 'Prijedlog je poslan administratoru.', $back);
    }

    /** GET /admin/kviz-dana: raspored za sljedećih 14 dana i prijedlozi kreatora. */
    public function index(): void
    {
        Auth::requireRole('admin');
        $today = date('Y-m-d');
        $last = date('Y-m-d', strtotime('+' . (self::DAYS - 1) . ' day'));
        $manual = DailyQuiz::scheduleBetween($today, $last);

        $days = [];
        for ($i = 0; $i < self::DAYS; $i++) {
            $day = date('Y-m-d', strtotime("+$i day"));
            $set = $manual[$day] ?? null;
            // Ako je postavljeni kviz u međuvremenu povučen, taj dan prikazuje automatski izbor.
            $days[] = [
                'day'    => $day,
                'manual' => $set,
                'shown'  => Quiz::dailyFor($day),
            ];
        }

        View::render('admin/daily', [
            'title'     => 'Kviz dana',
            'days'      => $days,
            'proposals' => DailyQuiz::pendingProposals(),
            'recent'    => DailyQuiz::recentDecisions(),
            'quizzes'   => Quiz::searchPublished('', null, 500, 0),
            'today'     => $today,
            'last'      => $last,
        ]);
    }

    /** POST /admin/kviz-dana: postavlja kviz za datum, ili odobrava prijedlog (proposal_id). */
    public function assign(): void
    {
        Auth::requireRole('admin');
        $adminId = (int) Auth::id();
        $day = $this->validDay(post('day'));

        $proposalId = post('proposal_id');
        if ($proposalId !== '') {
            $proposal = ctype_digit($proposalId) ? DailyQuiz::findProposal((int) $proposalId) : null;
            if ($proposal === null) {
                $this->back('error', 'Prijedlog ne postoji.', self::ADMIN);
            }
            if ($proposal['quiz_status'] !== 'published') {
                $this->back('error', 'Predloženi kviz više nije objavljen pa ga ne možete odobriti.', self::ADMIN);
            }
            if ($proposal['quiz_friends_only']) {
                $this->back('error', 'Predloženi kviz sada vide samo prijatelji autora pa ne može biti kviz dana.', self::ADMIN);
            }
            $replaced = DailyQuiz::acceptProposal((int) $proposal['id'], $day, $adminId);
            if ($replaced === null) {
                $this->back('warning', 'Prijedlog je već obrađen.', self::ADMIN);
            }
            Notifier::dailyAccepted($proposal, $day);
            $this->back('success', "Prijedlog je odobren: „{$proposal['quiz_title']}” je kviz dana " . fmt_date($day, 'd.m.Y.')
                . ($replaced ? ' Prethodni kviz za taj dan je zamijenjen.' : ''), self::ADMIN);
        }

        $quiz = ctype_digit(post('quiz_id')) ? Quiz::find((int) post('quiz_id')) : null;
        if ($quiz === null || $quiz['status'] !== 'published' || $quiz['friends_only']) {
            $this->back('error', 'Odaberite objavljeni kviz.', self::ADMIN);
        }
        $replaced = DailyQuiz::assign($day, (int) $quiz['id'], $adminId);
        $this->back('success', "„{$quiz['title']}” je kviz dana " . fmt_date($day, 'd.m.Y.')
            . ($replaced ? ' Prethodni kviz za taj dan je zamijenjen.' : ''), self::ADMIN);
    }

    /** POST /admin/kviz-dana/ukloni: dan se vraća na automatski izbor. */
    public function clear(): void
    {
        Auth::requireRole('admin');
        $day = $this->validDay(post('day'));
        DailyQuiz::clear($day);
        $this->back('success', 'Za ' . fmt_date($day, 'd.m.Y.') . ' kviz dana se ponovno bira automatski.', self::ADMIN);
    }

    /** POST /admin/kviz-dana/prijedlozi/{id}/odbij */
    public function reject(string $id): void
    {
        Auth::requireRole('admin');
        $proposal = DailyQuiz::findProposal($this->id($id));
        if ($proposal === null || !DailyQuiz::rejectProposal((int) $proposal['id'], (int) Auth::id())) {
            $this->back('warning', 'Prijedlog ne postoji ili je već obrađen.', self::ADMIN);
        }
        Notifier::dailyRejected($proposal);
        $this->back('success', 'Prijedlog je odbijen.', self::ADMIN);
    }

    /** Datum mora biti valjan i ne smije biti u prošlosti (prošli dani se ne mijenjaju). */
    private function validDay(string $raw): string
    {
        $d = \DateTime::createFromFormat('!Y-m-d', $raw);
        if ($d === false || $d->format('Y-m-d') !== $raw) {
            $this->back('error', 'Neispravan datum.', self::ADMIN);
        }
        if ($raw < date('Y-m-d')) {
            $this->back('error', 'Ne možete mijenjati kviz dana za prošle dane.', self::ADMIN);
        }
        return $raw;
    }
}
