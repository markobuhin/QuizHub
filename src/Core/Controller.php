<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\Quiz;

abstract class Controller
{
    protected function notFound(): never
    {
        http_response_code(404);
        View::render('errors/404');
        exit;
    }

    protected function forbidden(): never
    {
        http_response_code(403);
        View::render('errors/403');
        exit;
    }

    protected function id(string $raw): int
    {
        if (!ctype_digit($raw) || (int) $raw < 1) {
            $this->notFound();
        }
        return (int) $raw;
    }

    protected function back(string $type, string $message, string $path): never
    {
        Flash::add($type, $message);
        redirect($path);
    }

    protected function isFetch(): bool
    {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    }

    protected function redirectBack(string $fallback): never
    {
        $back = (string) ($_POST['back'] ?? '');
        redirect(preg_match('#^/[a-z0-9/_-]*$#i', $back) === 1 ? $back : $fallback);
    }

    protected function canManage(array $quiz): bool
    {
        return Auth::hasRole('admin') || (int) $quiz['author_id'] === Auth::id();
    }

    protected function manageableQuiz(string $rawId): array
    {
        Auth::requireRole('creator', 'admin');
        $quiz = Quiz::find($this->id($rawId));
        if ($quiz === null) {
            $this->notFound();
        }
        if (!$this->canManage($quiz)) {
            $this->forbidden();
        }
        return $quiz;
    }
}
