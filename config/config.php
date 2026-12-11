<?php
declare(strict_types=1);

use App\Core\Env;

// Sve tajne dolaze iz .env datoteke (nikad izravno u kodu).
return [
    'app' => [
        'debug' => filter_var(Env::get('APP_DEBUG', 'false'), FILTER_VALIDATE_BOOLEAN),
        'name'  => 'QuizHub',
    ],
    'db' => [
        'host' => Env::get('DB_HOST', '127.0.0.1'),
        'port' => (int) Env::get('DB_PORT', '3306'),
        'name' => Env::get('DB_NAME', 'quiz_app'),
        'user' => Env::get('DB_USER', 'root'),
        'pass' => Env::get('DB_PASS', ''),
    ],
    // Vanjski servis Open Trivia DB (bez kljuca). TRIVIA_MOCK=timeout|error|invalid za demonstraciju kvara.
    'trivia' => [
        'base_url' => Env::get('TRIVIA_BASE_URL', 'https://opentdb.com'),
        'timeout'  => (int) Env::get('TRIVIA_TIMEOUT', '8'),
        'mock'     => Env::get('TRIVIA_MOCK', ''),
    ],
    'gemini' => [
        'api_key' => Env::get('GEMINI_API_KEY', ''),
    ],
];
