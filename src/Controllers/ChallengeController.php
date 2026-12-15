<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\View;
use App\Models\Attempt;
use App\Models\Challenge;
use App\Models\Friendship;
use App\Models\Quiz;
use App\Services\Notifier;

/** Izazovi prijatelju: "riješio sam 3/3 za 40 s, možeš li bolje?" */
final class ChallengeController extends Controller
{
    public function index(): void
    {
        Auth::requireLogin();
        $userId = (int) Auth::id();
        $all = Challenge::forUser($userId);

        View::render('challenges/index', [
            'title'    => 'Izazovi',
            'received' => array_values(array_filter($all, static fn ($c) => $c['status'] === 'pending' && (int) $c['challenged_id'] === $userId)),
            'sent'     => array_values(array_filter($all, static fn ($c) => $c['status'] === 'pending' && (int) $c['challenger_id'] === $userId)),
            'finished' => array_values(array_filter($all, static fn ($c) => $c['status'] !== 'pending')),
            'userId'   => $userId,
        ]);
    }

    /** POST /kvizovi/{id}/izazovi: izazivač mora imati riješen kviz, a izazvani mora biti prijatelj. */
    public function store(string $id): void
    {
        Auth::requireLogin();
        $me = Auth::user();
        $quiz = Quiz::find($this->id($id));
        if ($quiz === null || $quiz['status'] !== 'published' || !Quiz::canView($quiz, $me)) {
            $this->notFound();
        }
        $back = '/kvizovi/' . $quiz['id'];

        $friendId = ctype_digit(post('friend_id')) ? (int) post('friend_id') : 0;
        if (!in_array($friendId, Friendship::friendIds((int) $me['id']), true)) {
            $this->back('error', 'Izazvati možete samo svoje prijatelje.', $back);
        }
        // Kviz samo za prijatelje autora: izazvani ga mora moći otvoriti (mora biti i autorov prijatelj).
        $friend = \App\Models\User::findById($friendId);
        if ($friend === null || !Quiz::canView($quiz, $friend)) {
            $this->back('warning', 'Ovaj kviz vide samo prijatelji autora, a taj prijatelj/ica to nije.', $back);
        }
        $best = Attempt::bestForUser((int) $quiz['id'], (int) $me['id']);
        if ($best === null) {
            $this->back('error', 'Prvo riješite kviz, pa izazovite prijatelja da vas pobijedi.', $back);
        }
        // Kviz s jednim pokušajem: prijatelj koji ga je već riješio ne bi mogao odgovoriti na izazov.
        if ($quiz['single_attempt'] && Attempt::bestForUser((int) $quiz['id'], $friendId) !== null) {
            $this->back('warning', 'Taj prijatelj/ica je već riješio/la ovaj kviz, a može se riješiti samo jednom.', $back);
        }
        if (Challenge::hasPending((int) $quiz['id'], (int) $me['id'], $friendId)) {
            $this->back('warning', 'Tog prijatelja ste već izazvali na ovaj kviz.', $back);
        }

        Challenge::create((int) $quiz['id'], (int) $me['id'], $friendId, (int) $best['id']);
        Notifier::challengeReceived($me, $friendId, $quiz, $best);
        $this->back('success', 'Izazov je poslan!', $back);
    }

    public function decline(string $id): void
    {
        Auth::requireLogin();
        $challenge = Challenge::find($this->id($id));
        if ($challenge === null || !Challenge::decline((int) $challenge['id'], (int) Auth::id())) {
            $this->back('error', 'Izazov ne postoji ili je već zatvoren.', '/izazovi');
        }
        Notifier::challengeDeclined($challenge);
        $this->back('success', 'Izazov je odbijen.', '/izazovi');
    }
}
