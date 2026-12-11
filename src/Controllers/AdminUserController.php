<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Paginator;
use App\Core\View;
use App\Models\User;

final class AdminUserController extends Controller
{
    private const PER_PAGE = 15;
    private const BACK = '/admin/korisnici';

    public function index(): void
    {
        Auth::requireRole('admin');
        $search = get('q');
        $pager = Paginator::make(User::countSearch($search), self::PER_PAGE);

        View::render('admin/users', [
            'title' => 'Korisnici',
            'users' => User::search($search, self::PER_PAGE, $pager['offset']),
            'roles' => User::roles(),
            'q'     => $search,
            'pager' => $pager,
        ]);
    }

    public function changeRole(string $id): void
    {
        Auth::requireRole('admin');
        $id = $this->id($id);
        $target = User::findById($id);
        if ($target === null) {
            $this->notFound();
        }
        $role = post('role');
        if (!in_array($role, ['user', 'creator', 'admin'], true)) {
            $this->back('error', 'Nepoznata uloga.', self::BACK);
        }
        if ($id === Auth::id()) {
            $this->back('error', 'Ne možete mijenjati vlastitu ulogu.', self::BACK);
        }
        User::setRole($id, $role);
        if ($role === 'creator' && $target['role'] === 'user') {
            \App\Services\Notifier::becameCreator($id);
        }
        $this->back('success', 'Uloga korisnika je promijenjena.', self::BACK);
    }

    public function toggleActive(string $id): void
    {
        Auth::requireRole('admin');
        $id = $this->id($id);
        $target = User::findById($id);
        if ($target === null) {
            $this->notFound();
        }
        if ($id === Auth::id()) {
            $this->back('error', 'Ne možete deaktivirati vlastiti račun.', self::BACK);
        }
        $activate = !(bool) $target['is_active'];
        User::setActive($id, $activate);
        $this->back('success', $activate ? 'Račun je aktiviran.' : 'Račun je deaktiviran. Korisnik je odmah izgubio pristup.', self::BACK);
    }
}
