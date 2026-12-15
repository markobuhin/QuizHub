<?php
declare(strict_types=1);

use App\Core\Env;
use App\Core\View;

define('ROOT_PATH', dirname(__DIR__));

// Jednostavan PSR-4 autoloader: App\Core\Router -> src/Core/Router.php
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = ROOT_PATH . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require ROOT_PATH . '/src/helpers.php';

Env::load(ROOT_PATH . '/.env');
date_default_timezone_set('Europe/Zagreb');

// Sigurnosne postavke sesije
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure'   => !empty($_SERVER['HTTPS']),
]);
// API je bez stanja (autentifikacija tokenom), pa mu sesija i kolačić nisu potrebni.
if (!str_contains((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/api/v1/')) {
    session_start();
}

// Sigurnosna zaglavlja za sve odgovore: preglednik ne pogađa vrstu sadržaja, stranica se ne smije
// umetati u tuđi <iframe> (clickjacking), a puna adresa se ne šalje drugim stranicama. PHP ne otkriva verziju.
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header_remove('X-Powered-By');
}

// Greske se zapisuju u log, a korisnik vidi opcu poruku (bez SQL-a, putanja i lozinki).
set_exception_handler(static function (Throwable $e): void {
    $dir = ROOT_PATH . '/storage/logs';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    error_log(sprintf("[%s] %s: %s in %s:%d\n", date('c'), get_class($e), $e->getMessage(), $e->getFile(), $e->getLine()), 3, $dir . '/app.log');

    if (!headers_sent()) {
        http_response_code(500);
    }
    // API uvijek vraća JSON/XML, nikad HTML i nikad detalje iznimke.
    $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (str_contains($path, '/api/v1/') && !headers_sent()) {
        App\Core\ApiResponse::error(500, 'Došlo je do pogreške na poslužitelju.');
    }
    if (config('app.debug')) {
        echo '<pre>' . e((string) $e) . '</pre>';
        return;
    }
    try {
        View::render('errors/500');
    } catch (Throwable) {
        echo 'Doslo je do pogreske. Pokusajte kasnije.';
    }
});
