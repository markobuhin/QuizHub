<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Paginator;
use App\Core\View;
use App\Models\Notification;

final class NotificationController extends Controller
{
    private const PER_PAGE = 10;

    public function index(): void
    {
        Auth::requireLogin();
        $userId = (int) Auth::id();
        $pager = Paginator::make(Notification::countForUser($userId), self::PER_PAGE);
        $items = Notification::forUser($userId, self::PER_PAGE, $pager['offset']);
        Notification::markAllRead($userId);

        View::render('notifications/index', [
            'title' => 'Moje obavijesti',
            'items' => $items,
            'pager' => $pager,
        ]);
    }

    public function dismiss(string $id): void
    {
        Auth::requireLogin();
        $deleted = Notification::deleteOne((int) Auth::id(), $this->id($id));

        if ($this->isFetch()) {
            http_response_code($deleted ? 204 : 404);
            return;
        }
        $page = (int) ($_POST['page'] ?? 1);
        $this->redirectBack('/moje-obavijesti' . ($page > 1 ? '?page=' . $page : ''));
    }

    public function markRead(): void
    {
        Auth::requireLogin();
        Notification::markAllRead((int) Auth::id());
        if ($this->isFetch()) {
            http_response_code(204);
            return;
        }
        redirect('/moje-obavijesti');
    }

    public function clear(): void
    {
        Auth::requireLogin();
        Notification::deleteAll((int) Auth::id());
        if ($this->isFetch()) {
            http_response_code(204);
            return;
        }
        $this->back('success', 'Obavijesti su obrisane.', '/moje-obavijesti');
    }
}
