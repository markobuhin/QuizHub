<?php
declare(strict_types=1);

namespace App\Core;

use App\Models\Quiz;

/** Zajedničke pomoćne metode za kontrolere. */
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

    /** Pretvara ID iz URL-a u int; nevaljan ID je 404. */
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

    /** Autor smije uređivati samo svoje kvizove, administrator sve. */
    protected function canManage(array $quiz): bool
    {
        return Auth::hasRole('admin') || (int) $quiz['author_id'] === Auth::id();
    }

    /** Dohvaća kviz za uređivanje: 404 ako ne postoji, 403 ako nije tvoj. */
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
