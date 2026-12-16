<?php
declare(strict_types=1);

use App\Core\Csrf;

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function config(string $key, mixed $default = null): mixed
{
    static $cfg = null;
    $cfg ??= require ROOT_PATH . '/config/config.php';

    $value = $cfg;
    foreach (explode('.', $key) as $segment) {
        if (!is_array($value) || !array_key_exists($segment, $value)) {
            return $default;
        }
        $value = $value[$segment];
    }
    return $value;
}

function base_path(): string
{
    $dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
    return ($dir === '/' || $dir === '.') ? '' : rtrim($dir, '/');
}

function url(string $path = '/'): string
{
    return base_path() . '/' . ltrim($path, '/');
}

function asset(string $path): string
{
    $path = ltrim($path, '/');
    $file = dirname(__DIR__) . '/public/assets/' . $path;
    $version = is_file($file) ? '?v=' . filemtime($file) : '';
    return url('assets/' . $path) . $version;
}

function current_path(): string
{
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    return '/' . trim(substr($path, strlen(base_path())), '/');
}

function is_current(string $path): bool
{
    $current = current_path();
    if ($path === '/') {
        return $current === '/';
    }
    return $current === $path || str_starts_with($current, rtrim($path, '/') . '/');
}

function nav_attr(string $path): string
{
    return is_current($path) ? ' aria-current="page"' : '';
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
}

function post(string $key, bool $trim = true): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        return '';
    }
    return $trim ? trim($value) : $value;
}

function get(string $key): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

function post_array(string $key): array
{
    $value = $_POST[$key] ?? [];
    if (!is_array($value)) {
        return [];
    }
    return array_map(static fn ($v) => is_string($v) ? $v : '', $value);
}

function fmt_date(?string $date, string $format = 'd.m.Y.'): string
{
    $ts = $date ? strtotime($date) : false;
    return $ts ? date($format, $ts) : '';
}

function time_ago(?string $date): string
{
    $ts = $date ? strtotime($date) : false;
    if (!$ts) {
        return '';
    }
    $diff = time() - $ts;
    if ($diff < 60) {
        return 'upravo';
    }
    if ($diff < 3600) {
        return 'prije ' . intdiv($diff, 60) . ' min';
    }
    if ($diff < 86400) {
        return 'prije ' . intdiv($diff, 3600) . ' h';
    }
    $days = intdiv($diff, 86400);
    if ($days === 1) {
        return 'jučer';
    }
    return $days < 7 ? "prije $days dana" : date('d.m.Y.', $ts);
}

function like_patterns(string $search): array
{
    $words = preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $patterns = [];
    foreach (array_slice($words, 0, 5) as $word) {
        $patterns[] = '%' . addcslashes($word, '\\%_') . '%';
    }
    return $patterns;
}

function slugify(string $text): string
{
    $text = strtr(mb_strtolower($text, 'UTF-8'), ['č' => 'c', 'ć' => 'c', 'š' => 's', 'ž' => 'z', 'đ' => 'd']);
    $text = trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');
    return $text !== '' ? $text : 'kategorija';
}

function page_url(int $page): string
{
    $query = $_GET;
    $query['page'] = $page;
    $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    return $path . '?' . http_build_query($query);
}

function status_label(string $status): string
{
    return ['draft' => 'Nacrt', 'published' => 'Objavljeno', 'withdrawn' => 'Povučeno'][$status] ?? $status;
}

function question_type_label(string $type): string
{
    return [
        'single_choice'   => 'Jedan točan odgovor',
        'multiple_choice' => 'Više točnih odgovora',
        'fill_in'         => 'Nadopunjavanje',
    ][$type] ?? $type;
}

function fmt_duration(int $seconds): string
{
    $m = intdiv($seconds, 60);
    $s = $seconds % 60;
    return $m > 0 ? sprintf('%d min %d s', $m, $s) : sprintf('%d s', $s);
}

function absolute_url(string $path): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . url($path);
}

function iso_date(?string $value): ?string
{
    $ts = $value ? strtotime($value) : false;
    return $ts ? date('c', $ts) : null;
}
