<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\User;

final class Auth
{
    // Hash nepostojeće lozinke: koristi se da prijava s nepoznatim e-mailom traje jednako dugo
    // kao prijava s poznatim (sprječava otkrivanje koji e-mailovi postoje).
    private const DUMMY_HASH = '$2y$10$DyQ8bsMxvqJs09x2iXEbm.rp9//5f2VrN04evr/Uqy6/puVk12Yhe';

    private static ?array $user = null;
    private static bool $loaded = false;

    /** @return string 'ok' | 'invalid' | 'inactive' */
    public static function attempt(string $email, string $password): string
    {
        $user = User::findByEmail($email);
        $valid = password_verify($password, $user['password_hash'] ?? self::DUMMY_HASH);

        if ($user === null || !$valid) {
            return 'invalid';
        }
        if (!(int) $user['is_active']) {
            return 'inactive';
        }
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            User::updatePassword((int) $user['id'], $password);
        }
        self::login((int) $user['id']);
        return 'ok';
    }

    public static function login(int $userId): void
    {
        session_regenerate_id(true); // zaštita od session fixationa
        unset($_SESSION['_csrf']);
        $_SESSION['user_id'] = $userId;
        self::$loaded = false;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        self::$user = null;
        self::$loaded = true;
    }

    /**
     * Trenutni korisnik. Učitava se iz baze pri SVAKOM zahtjevu, pa deaktivirani račun
     * (ili promijenjena uloga) odmah vrijedi i za već otvorene sesije.
     */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;
        self::$user = null;

        $id = $_SESSION['user_id'] ?? null;
        if (!is_int($id)) {
            return null;
        }
        $user = User::findById($id);
        if ($user === null || !(int) $user['is_active']) {
            unset($_SESSION['user_id']);
            return null;
        }
        unset($user['password_hash']);
        self::$user = $user;
        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function hasRole(string ...$roles): bool
    {
        $u = self::user();
        return $u !== null && in_array($u['role'], $roles, true);
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            Flash::add('warning', 'Za pristup ovoj stranici potrebno je prijaviti se.');
            redirect('/prijava');
        }
    }

    /** Provjera ovlasti na backendu (skrivanje gumba u sučelju nije zaštita). */
    public static function requireRole(string ...$roles): void
    {
        self::requireLogin();
        if (!self::hasRole(...$roles)) {
            http_response_code(403);
            View::render('errors/403', ['roles' => $roles]);   // stranica kaže kome je dostupna
            exit;
        }
    }
}
