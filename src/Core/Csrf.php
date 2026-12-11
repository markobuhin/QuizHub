<?php
declare(strict_types=1);

namespace App\Core;

final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    /** Poziva se automatski za svaki POST zahtjev (osim /api/, koji koristi token u zaglavlju). */
    public static function verify(): void
    {
        $sent = $_POST['_csrf'] ?? '';
        $expected = $_SESSION['_csrf'] ?? '';

        // Prazan token se nikad ne smije prihvatiti (inače bi '' === '' prošlo bez sesije).
        if (!is_string($sent) || !is_string($expected) || $expected === '' || !hash_equals($expected, $sent)) {
            http_response_code(403);   // 419 nije standardan: Apache ga pretvara u 500
            View::render('errors/419');
            exit;
        }
    }
}
