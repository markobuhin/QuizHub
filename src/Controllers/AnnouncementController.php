<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\HtmlSanitizer;
use App\Core\Paginator;
use App\Core\Validator;
use App\Core\View;
use App\Models\Announcement;
use App\Models\Category;
use App\Models\Quiz;
use App\Services\DailyAnnouncement;

/** Novosti (javne obavijesti): javni popis i detalj te administracija (samo administrator). */
final class AnnouncementController extends Controller
{
    private const PER_PAGE = 5;
    private const ADMIN = '/admin/obavijesti';

    // ---------- javni dio ----------

    public function index(): void
    {
        DailyAnnouncement::sync();
        $search = get('q');
        $catRaw = get('kategorija');
        $categoryId = $catRaw !== '' && ctype_digit($catRaw) ? (int) $catRaw : null;

        $pager = Paginator::make(Announcement::countPublished($search, $categoryId), self::PER_PAGE);
        View::render('announcements/index', [
            'title'      => 'Novosti',
            'items'      => Announcement::published(self::PER_PAGE, $pager['offset'], $search, $categoryId),
            'categories' => Category::all(),
            'q'          => $search,
            'categoryId' => $categoryId,
            'pager'      => $pager,
        ]);
    }

    public function show(string $id): void
    {
        $item = Announcement::find($this->id($id));
        // Nacrt vidi samo administrator (pregled prije objave); ostalima je 404.
        if ($item === null || ($item['status'] !== 'published' && !Auth::hasRole('admin'))) {
            $this->notFound();
        }
        // Pročitana novost više se ne prikazuje u prozorčiću sa zvoncem (na /obavijesti ostaje).
        if (Auth::check() && $item['status'] === 'published') {
            Announcement::markSeen((int) Auth::id(), (int) $item['id']);
        }
        View::render('announcements/show', ['title' => $item['title'], 'item' => $item]);
    }

    /** ✕ uz novost u prozorčiću: sakrij je iz prozorčića bez otvaranja. */
    public function hide(string $id): void
    {
        Auth::requireLogin();
        $item = Announcement::find($this->id($id));
        $ok = $item !== null && $item['status'] === 'published';
        if ($ok) {
            Announcement::markSeen((int) Auth::id(), (int) $item['id']);
        }
        if ($this->isFetch()) {
            http_response_code($ok ? 204 : 404);
            return;
        }
        $this->redirectBack('/obavijesti');
    }

    // ---------- administracija ----------

    public function adminIndex(): void
    {
        Auth::requireRole('admin');
        $pager = Paginator::make(Announcement::countAll(), 10);
        View::render('admin/announcements', [
            'title' => 'Novosti',
            'items' => Announcement::all(10, $pager['offset']),
            'pager' => $pager,
        ]);
    }

    public function create(): void
    {
        Auth::requireRole('admin');
        $this->renderForm(null, ['title' => '', 'content' => '', 'quiz_id' => '', 'category_id' => ''], []);
    }

    public function store(): void
    {
        Auth::requireRole('admin');
        [$form, $data, $errors] = $this->validate();
        if ($errors !== []) {
            http_response_code(422);
            $this->renderForm(null, $form, $errors);
            return;
        }
        $id = Announcement::create((int) Auth::id(), $data['title'], $data['content'], $data['quiz_id'], $data['category_id']);
        if (post('publish') === '1') {
            Announcement::setStatus($id, 'published');
            $this->back('success', 'Novost je objavljena.', self::ADMIN);
        }
        $this->back('success', 'Novost je spremljena kao nacrt.', self::ADMIN . "/$id/uredi");
    }

    public function edit(string $id): void
    {
        $item = $this->adminItem($id);
        $this->renderForm($item, [
            'title'       => $item['title'],
            'content'     => $item['content'],
            'quiz_id'     => (string) ($item['quiz_id'] ?? ''),
            'category_id' => (string) ($item['category_id'] ?? ''),
        ], []);
    }

    public function update(string $id): void
    {
        $item = $this->adminItem($id);
        [$form, $data, $errors] = $this->validate();
        if ($errors !== []) {
            http_response_code(422);
            $this->renderForm($item, $form, $errors);
            return;
        }
        Announcement::update((int) $item['id'], $data['title'], $data['content'], $data['quiz_id'], $data['category_id']);
        $this->back('success', 'Promjene su spremljene.', self::ADMIN . "/{$item['id']}/uredi");
    }

    public function publish(string $id): void
    {
        $item = $this->adminItem($id);
        Announcement::setStatus((int) $item['id'], 'published');
        $this->back('success', 'Novost je objavljena.', self::ADMIN);
    }

    public function unpublish(string $id): void
    {
        $item = $this->adminItem($id);
        Announcement::setStatus((int) $item['id'], 'draft');
        $this->back('success', 'Novost je povučena iz javnog prikaza.', self::ADMIN);
    }

    public function destroy(string $id): void
    {
        $item = $this->adminItem($id);
        Announcement::delete((int) $item['id']);
        $this->back('success', 'Novost je obrisana.', self::ADMIN);
    }

    private function adminItem(string $id): array
    {
        Auth::requireRole('admin');
        $item = Announcement::find($this->id($id));
        if ($item === null) {
            $this->notFound();
        }
        return $item;
    }

    /** @return array{0:array,1:array,2:array} */
    private function validate(): array
    {
        $form = [
            'title'       => post('title'),
            'content'     => post('content', false),
            'quiz_id'     => post('quiz_id'),
            'category_id' => post('category_id'),
        ];
        $v = new Validator($form);
        $v->required('title', 'Naslov')->length('title', 'Naslov', 3, 150)->length('content', 'Sadržaj', 0, 50000);
        $errors = $v->errors();

        $content = HtmlSanitizer::clean($form['content']);
        if (trim(strip_tags($content)) === '') {
            $errors['content'] ??= 'Sadržaj je obavezno polje.';
        }

        $quizId = null;
        if ($form['quiz_id'] !== '') {
            $quiz = ctype_digit($form['quiz_id']) ? Quiz::find((int) $form['quiz_id']) : null;
            if ($quiz === null || $quiz['status'] !== 'published' || $quiz['friends_only']) {
                $errors['quiz_id'] = 'Odaberite objavljeni kviz.';
            } else {
                $quizId = (int) $quiz['id'];
            }
        }
        $categoryId = null;
        if ($form['category_id'] !== '') {
            $category = ctype_digit($form['category_id']) ? Category::find((int) $form['category_id']) : null;
            if ($category === null) {
                $errors['category_id'] = 'Odaberite postojeću kategoriju.';
            } else {
                $categoryId = (int) $category['id'];
            }
        }

        $data = ['title' => $form['title'], 'content' => $content, 'quiz_id' => $quizId, 'category_id' => $categoryId];
        return [$form, $data, $errors];
    }

    private function renderForm(?array $item, array $form, array $errors): void
    {
        View::render('admin/announcement_form', [
            'title'   => $item ? 'Uredi novost' : 'Nova novost',
            'item'    => $item,
            'form'    => $form,
            'errors'  => $errors,
            'quizzes'    => Quiz::searchPublished('', null, 200, 0),
            'categories' => Category::all(),
        ]);
    }
}
