<?php
declare(strict_types=1);

namespace App\Core;

use finfo;

/** Siguran prijenos slike: provjera stvarnog tipa i veličine, nasumično ime datoteke. */
final class ImageUpload
{
    private const MAX_BYTES = 2 * 1024 * 1024;
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    private const DIR = 'uploads/quizzes';

    /** @return array{path:?string,error:?string} path je null ako datoteka nije odabrana */
    public static function store(string $field): array
    {
        $file = $_FILES[$field] ?? null;
        if (!is_array($file) || !isset($file['error']) || is_array($file['error'])
            || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return ['path' => null, 'error' => null];
        }
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > self::MAX_BYTES) {
            return self::fail('Slika je prevelika (najviše 2 MB).');
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return self::fail('Prijenos slike nije uspio. Pokušajte ponovno.');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);   // pravi tip, ne onaj koji kaže preglednik
        if (!isset(self::TYPES[$mime])) {
            return self::fail('Dopuštene su samo JPG, PNG i WebP slike.');
        }
        if (@getimagesize($file['tmp_name']) === false) {
            return self::fail('Datoteka nije valjana slika.');
        }

        $dir = ROOT_PATH . '/public/' . self::DIR;
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            return self::fail('Slika se trenutno ne može spremiti.');
        }
        $name = bin2hex(random_bytes(16)) . '.' . self::TYPES[$mime];
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            return self::fail('Slika se trenutno ne može spremiti.');
        }
        return ['path' => self::DIR . '/' . $name, 'error' => null];
    }

    public static function delete(?string $path): void
    {
        if ($path !== null && preg_match('#^' . self::DIR . '/[a-f0-9]{32}\.(jpg|png|webp)$#', $path)) {
            @unlink(ROOT_PATH . '/public/' . $path);
        }
    }

    private static function fail(string $message): array
    {
        return ['path' => null, 'error' => $message];
    }
}
