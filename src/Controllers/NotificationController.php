<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Paginator;
use App\Core\View;
use App\Models\Notification;

/** Osobne obavijesti prijavljenog korisnika. */
final class NotificationController extends Controller
{
    private const PER_PAGE = 10;

    public function index(): void
    {
        Auth::requireLogin();
        $userId = (int) Auth::id();
        $pager = Paginator::make(Notification::countForUser($userId), self::PER_PAGE);
        // Najprije dohvati (da se nepročitane istaknu), zatim označi kao pročitane.
        $items = Notification::forUser($userId, self::PER_PAGE, $pager['offset']);
        Notification::markAllRead($userId);

        View::render('notifications/index', [
            'title' => 'Moje obavijesti',
            'items' => $items,
            'pager' => $pager,
        ]);
    }

    public function clear(): void
    {
        Auth::requireLogin();
        Notification::deleteAll((int) Auth::id());
        $this->back('success', 'Obavijesti su obrisane.', '/moje-obavijesti');
    }
}
