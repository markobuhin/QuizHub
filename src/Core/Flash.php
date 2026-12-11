<?php
declare(strict_types=1);

namespace App\Core;

/** Poruke koje se prikazuju jednom, nakon preusmjeravanja (uspjeh, greška, upozorenje). */
final class Flash
{
    public static function add(string $type, string $message): void
    {
        $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
    }

    public static function pull(): array
    {
        $messages = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $messages;
    }
}
