<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\View;
use App\Models\Category;
use PDOException;

final class CategoryController extends Controller
{
    private const BACK = '/admin/kategorije';

    public function index(): void
    {
        Auth::requireRole('admin');
        View::render('admin/categories', ['title' => 'Kategorije', 'categories' => Category::allWithCounts()]);
    }

    public function store(): void
    {
        Auth::requireRole('admin');
        [$name, $description, $error] = $this->input();
        if ($error === null && Category::nameExists($name)) {
            $error = 'Kategorija s tim nazivom već postoji.';
        }
        if ($error !== null) {
            $this->back('error', $error, self::BACK);
        }
        Category::create($name, $description);
        $this->back('success', 'Kategorija je dodana.', self::BACK);
    }

    public function update(string $id): void
    {
        Auth::requireRole('admin');
        $id = $this->id($id);
        if (Category::find($id) === null) {
            $this->notFound();
        }
        [$name, $description, $error] = $this->input();
        if ($error === null && Category::nameExists($name, $id)) {
            $error = 'Kategorija s tim nazivom već postoji.';
        }
        if ($error !== null) {
            $this->back('error', $error, self::BACK);
        }
        Category::update($id, $name, $description);
        $this->back('success', 'Kategorija je spremljena.', self::BACK);
    }

    /** Pravilo: kategorija koja sadrži kvizove ne može se obrisati. */
    public function destroy(string $id): void
    {
        Auth::requireRole('admin');
        $id = $this->id($id);
        if (Category::find($id) === null) {
            $this->notFound();
        }
        $count = Category::quizCount($id);
        if ($count > 0) {
            $this->back('error', "Kategorija se ne može obrisati jer sadrži kvizova: $count. Prvo ih premjestite u drugu kategoriju.", self::BACK);
        }
        try {
            Category::delete($id);
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {   // strani ključ (utrka s novim kvizom)
                throw $e;
            }
            $this->back('error', 'Kategorija se ne može obrisati jer se koristi.', self::BACK);
        }
        $this->back('success', 'Kategorija je obrisana.', self::BACK);
    }

    /** @return array{0:string,1:?string,2:?string} naziv, opis, greška */
    private function input(): array
    {
        $name = post('name');
        $description = post('description');
        $error = null;
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            $error = 'Naziv kategorije mora imati između 2 i 80 znakova.';
        } elseif (mb_strlen($description) > 255) {
            $error = 'Opis kategorije može imati najviše 255 znakova.';
        }
        return [$name, $description === '' ? null : $description, $error];
    }
}
