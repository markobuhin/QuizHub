<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\View;
use App\Models\CreatorRequest;
use App\Services\Notifier;

final class CreatorRequestController extends Controller
{
    /** Registrirani korisnik traži ulogu kreatora. */
    public function store(): void
    {
        Auth::requireLogin();
        $userId = Auth::id();

        if (!Auth::hasRole('user')) {
            $this->back('warning', 'Zahtjev je potreban samo registriranim korisnicima.', '/profil');
        }
        if (CreatorRequest::hasPending($userId)) {
            $this->back('warning', 'Vaš zahtjev već čeka odluku administratora.', '/profil');
        }
        CreatorRequest::create($userId);
        $this->back('success', 'Zahtjev je poslan administratoru.', '/profil');
    }

    public function index(): void
    {
        Auth::requireRole('admin');
        View::render('admin/requests', ['title' => 'Zahtjevi za kreatora', 'requests' => CreatorRequest::pending()]);
    }

    public function decide(string $id): void
    {
        Auth::requireRole('admin');
        $id = $this->id($id);
        $decision = post('decision');
        if (!in_array($decision, ['approve', 'reject'], true)) {
            $this->back('error', 'Nepoznata odluka.', '/admin/zahtjevi');
        }
        $userId = CreatorRequest::decide($id, $decision === 'approve');
        if ($userId === null) {
            $this->back('warning', 'Zahtjev je već obrađen.', '/admin/zahtjevi');
        }
        // Korisnik dobiva obavijest o odluci, a kod odobrenja i svi njegovi prijatelji.
        $decision === 'approve' ? Notifier::becameCreator($userId) : Notifier::creatorRejected($userId);
        $this->back('success', $decision === 'approve' ? 'Zahtjev je odobren: korisnik sada ima ulogu kreatora.' : 'Zahtjev je odbijen.', '/admin/zahtjevi');
    }
}
