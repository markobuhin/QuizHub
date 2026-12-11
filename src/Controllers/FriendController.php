<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\View;
use App\Models\Friendship;
use App\Models\User;
use App\Services\Notifier;
use PDOException;

/** Prijatelji: slanje, prihvaćanje i odbijanje zahtjeva te uklanjanje prijatelja. */
final class FriendController extends Controller
{
    private const BACK = '/prijatelji';

    public function index(): void
    {
        Auth::requireLogin();
        $userId = (int) Auth::id();
        View::render('friends/index', [
            'title'    => 'Prijatelji',
            'friends'  => Friendship::friends($userId),
            'incoming' => Friendship::incoming($userId),
            'outgoing' => Friendship::outgoing($userId),
        ]);
    }

    /** Zahtjev po korisničkom imenu (obrazac na /prijatelji ili gumb uz autora kviza). */
    public function send(): void
    {
        Auth::requireLogin();
        $me = Auth::user();
        $back = $this->safeBack();
        $target = User::findByUsername(post('username'));

        // Neaktivni računi se ponašaju kao da ne postoje.
        if ($target === null || !$target['is_active']) {
            $this->back('error', 'Korisnik s tim korisničkim imenom ne postoji.', $back);
        }
        if ((int) $target['id'] === (int) $me['id']) {
            $this->back('error', 'Ne možete sami sebi poslati zahtjev.', $back);
        }

        $existing = Friendship::between((int) $me['id'], (int) $target['id']);
        if ($existing !== null) {
            if ($existing['status'] === 'accepted') {
                $this->back('warning', "Vi i {$target['username']} već ste prijatelji.", $back);
            }
            // Ako je druga strana već poslala zahtjev meni, slanje znači prihvaćanje.
            if ((int) $existing['addressee_id'] === (int) $me['id']
                && Friendship::accept((int) $existing['id'], (int) $me['id']) !== null) {
                Notifier::friendAccepted($me, (int) $target['id']);
                $this->back('success', "Vi i {$target['username']} sada ste prijatelji.", $back);
            }
            $this->back('warning', 'Zahtjev je već poslan i čeka odgovor.', $back);
        }

        try {
            Friendship::request((int) $me['id'], (int) $target['id']);
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {   // dvostruki klik: jedinstveni ključ para
                throw $e;
            }
            $this->back('warning', 'Zahtjev je već poslan i čeka odgovor.', $back);
        }
        Notifier::friendRequest($me, (int) $target['id']);
        $this->back('success', "Zahtjev za prijateljstvo poslan je korisniku {$target['username']}.", $back);
    }

    public function accept(string $id): void
    {
        Auth::requireLogin();
        $me = Auth::user();
        $requesterId = Friendship::accept($this->id($id), (int) $me['id']);
        if ($requesterId === null) {
            $this->back('error', 'Zahtjev ne postoji ili je već obrađen.', self::BACK);
        }
        Notifier::friendAccepted($me, $requesterId);
        $this->back('success', 'Zahtjev je prihvaćen.', self::BACK);
    }

    /** Odbij primljeni zahtjev, povuci poslani ili ukloni prijatelja. */
    public function remove(string $id): void
    {
        Auth::requireLogin();
        if (!Friendship::remove($this->id($id), (int) Auth::id())) {
            $this->back('error', 'Zapis ne postoji.', self::BACK);
        }
        $this->back('success', 'Gotovo.', self::BACK);
    }

    /** Povratak samo na lokalnu putanju (zaštita od otvorenog preusmjeravanja). */
    private function safeBack(): string
    {
        $back = post('back');
        return preg_match('#^/[a-z0-9/_-]*$#i', $back) === 1 ? $back : self::BACK;
    }
}
