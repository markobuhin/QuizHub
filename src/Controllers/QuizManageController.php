<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\HtmlSanitizer;
use App\Core\ImageUpload;
use App\Core\Paginator;
use App\Core\Validator;
use App\Core\View;
use App\Models\Category;
use App\Models\Question;
use App\Models\Quiz;
use App\Services\QuestionInput;
use DateTime;
use Throwable;

/** CMS za kvizove: kreator upravlja svojim kvizovima, administrator svima. */
final class QuizManageController extends Controller
{
    private const PER_PAGE = 10;
    private const LIST = '/upravljanje/kvizovi';
    private const MAX_NEW_QUESTIONS = 30;   // pitanja koja se mogu upisati već na obrascu "Novi kviz"

    public function index(): void
    {
        Auth::requireRole('creator', 'admin');
        $authorId = Auth::hasRole('admin') ? null : Auth::id();
        // Pretraga i filtar po statusu (nepoznat status iz URL-a se zanemaruje).
        $search = mb_substr(get('q'), 0, 100);
        $status = in_array(get('status'), Quiz::STATUSES, true) ? get('status') : null;
        $pager = Paginator::make(Quiz::countForManagement($authorId, $search, $status), self::PER_PAGE);

        View::render('manage/quizzes', [
            'title'   => 'Upravljanje kvizovima',
            'quizzes' => Quiz::listForManagement($authorId, self::PER_PAGE, $pager['offset'], $search, $status),
            'pager'   => $pager,
            'isAdmin' => Auth::hasRole('admin'),
            'search'  => $search,
            'status'  => $status,
        ]);
    }

    public function create(): void
    {
        Auth::requireRole('creator', 'admin');
        $this->renderForm(null, $this->emptyForm(), []);
    }

    public function store(): void
    {
        Auth::requireRole('creator', 'admin');
        [$form, $data, $errors] = $this->validate(null);
        [$questionForms, $questions, $questionErrors] = $this->newQuestions();
        if ($questionErrors !== []) {
            $errors['questions'] = 'Neka pitanja nisu ispravna. Ispravite označena polja ili obrišite nepotpuno pitanje.';
        }

        $upload = ['path' => null, 'error' => null];
        if ($errors === []) {
            $upload = ImageUpload::store('image');
            if ($upload['error'] !== null) {
                $errors['image'] = $upload['error'];
            }
        }
        if ($errors !== []) {
            http_response_code(422);
            $this->renderForm(null, $form, $errors, $questionForms, $questionErrors);
            return;
        }

        $data['image_path'] = $upload['path'];
        // Kviz i sva pitanja spremaju se zajedno: ako bilo što ne uspije, ne ostaje kviz s dijelom pitanja.
        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $id = Quiz::create((int) Auth::id(), $data);
            foreach ($questions as $q) {
                Question::create($id, $q['type'], $q['question_text'], $q['answers'], $q['approved']);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            ImageUpload::delete($upload['path']);   // nema siročadi u uploads/ ako upis ne uspije
            throw $e;
        }

        $n = count($questions);
        $message = $n === 0
            ? 'Kviz je spremljen kao nacrt. Dodajte pitanja, odobrite ih i objavite kviz.'
            : "Kviz je spremljen kao nacrt s $n " . ($n === 1 ? 'pitanjem' : 'pitanja')
              . '. Provjerite pitanja i objavite kviz kad su sva odobrena.';
        $this->back('success', $message, self::LIST . "/$id/uredi");
    }

    public function edit(string $id): void
    {
        $quiz = $this->manageableQuiz($id);
        $this->renderForm($quiz, $this->formFromQuiz($quiz), []);
    }

    public function update(string $id): void
    {
        $quiz = $this->manageableQuiz($id);
        [$form, $data, $errors] = $this->validate((int) $quiz['id']);

        $upload = ['path' => null, 'error' => null];
        if ($errors === []) {
            $upload = ImageUpload::store('image');
            if ($upload['error'] !== null) {
                $errors['image'] = $upload['error'];
            }
        }
        if ($errors !== []) {
            http_response_code(422);
            $this->renderForm($quiz, $form, $errors);
            return;
        }

        $oldImage = $quiz['image_path'];
        $data['image_path'] = $oldImage;
        if ($upload['path'] !== null) {
            $data['image_path'] = $upload['path'];
        } elseif (post('remove_image') === '1') {
            $data['image_path'] = null;
        }

        try {
            Quiz::update((int) $quiz['id'], $data);
        } catch (Throwable $e) {
            ImageUpload::delete($upload['path']);
            throw $e;
        }
        if ($data['image_path'] !== $oldImage) {
            ImageUpload::delete($oldImage);
        }
        $this->back('success', 'Promjene su spremljene.', self::LIST . "/{$quiz['id']}/uredi");
    }

    /** Objava je moguća tek kad kviz ima pitanja i kad su SVA pitanja odobrena. */
    public function publish(string $id): void
    {
        $quiz = $this->manageableQuiz($id);
        $counts = Question::counts((int) $quiz['id']);
        $edit = self::LIST . "/{$quiz['id']}/uredi";

        if ($counts['total'] < 1) {
            $this->back('error', 'Kviz se ne može objaviti bez pitanja.', $edit);
        }
        if ($counts['approved'] < $counts['total']) {
            $waiting = $counts['total'] - $counts['approved'];
            $this->back('error', "Prije objave odobrite sva pitanja (čeka odobrenje: $waiting).", $edit);
        }
        Quiz::setStatus((int) $quiz['id'], 'published');
        if ($quiz['published_at'] === null) {   // samo prva objava, ne ponovna nakon povlačenja
            \App\Services\Notifier::quizPublished($quiz);
            \App\Services\QuizAnnouncement::onFirstPublish((int) $quiz['id'], (array) Auth::user());   // samo admin
        }
        $this->back('success', 'Kviz je objavljen.', $edit);
    }

    public function withdraw(string $id): void
    {
        $quiz = $this->manageableQuiz($id);
        Quiz::setStatus((int) $quiz['id'], 'withdrawn');
        $this->back('success', 'Kviz je povučen iz javnog prikaza.', self::LIST . "/{$quiz['id']}/uredi");
    }

    public function destroy(string $id): void
    {
        $quiz = $this->manageableQuiz($id);
        Quiz::delete((int) $quiz['id']);
        ImageUpload::delete($quiz['image_path']);
        $this->back('success', 'Kviz je obrisan.', self::LIST);
    }

    // ---------- pomoćne metode ----------

    /**
     * @param ?list<array> $questionForms blokovi pitanja na obrascu "Novi kviz" (ponovni prikaz nakon greške)
     * @param array<int,array<string,string>> $questionErrors greške po bloku pitanja
     */
    private function renderForm(?array $quiz, array $form, array $errors, ?array $questionForms = null, array $questionErrors = []): void
    {
        View::render('manage/quiz_form', [
            'newQuestions'    => $quiz ? [] : ($questionForms ?: [QuestionInput::emptyForm()]),
            'questionErrors'  => $questionErrors,
            'answerRows'      => QuestionInput::ANSWER_ROWS,
            'maxNewQuestions' => self::MAX_NEW_QUESTIONS,
            'title'      => $quiz ? 'Uredi kviz' : 'Novi kviz',
            'quiz'       => $quiz,
            'form'       => $form,
            'errors'     => $errors,
            'categories' => Category::all(),
            'questions'  => $quiz ? Question::forQuiz((int) $quiz['id']) : [],
            // Kviz dana: nadolazeći datumi i zadnji prijedlog (samo kod uređivanja)
            'dailyDays'     => $quiz ? \App\Models\DailyQuiz::upcomingForQuiz((int) $quiz['id']) : [],
            'dailyProposal' => $quiz ? \App\Models\DailyQuiz::latestProposal((int) $quiz['id']) : null,
        ]);
    }

    private function emptyForm(): array
    {
        return ['title' => '', 'category_id' => '', 'summary' => '', 'keywords' => '', 'content' => '',
                'time_limit_minutes' => '', 'available_from' => '', 'available_until' => '', 'single_attempt' => false,
                'friends_only' => false];
    }

    private function formFromQuiz(array $q): array
    {
        $dt = static fn (?string $v): string => $v ? date('Y-m-d\TH:i', strtotime($v)) : '';
        return [
            'title'              => $q['title'],
            'category_id'        => (string) $q['category_id'],
            'summary'            => $q['summary'],
            'keywords'           => (string) $q['keywords'],
            'content'            => (string) $q['content'],
            'time_limit_minutes' => $q['time_limit_seconds'] ? (string) intdiv((int) $q['time_limit_seconds'], 60) : '',
            'available_from'     => $dt($q['available_from']),
            'available_until'    => $dt($q['available_until']),
            'single_attempt'     => (bool) $q['single_attempt'],
            'friends_only'       => (bool) $q['friends_only'],
        ];
    }

    /**
     * Pitanja upisana na obrascu "Novi kviz": questions[N][type|question_text|answers|correct|accepted|approved].
     * Potpuno prazni blokovi se preskaču, pa je unos pitanja neobavezan.
     * @return array{0:list<array>,1:list<array>,2:array<int,array<string,string>>} forme za prikaz, ispravna pitanja, greške po bloku
     */
    private function newQuestions(): array
    {
        $raw = $_POST['questions'] ?? [];
        if (!is_array($raw)) {
            return [[], [], []];
        }
        $forms = $questions = $errors = [];
        foreach ($raw as $block) {
            if (!is_array($block) || QuestionInput::isBlank($block)) {
                continue;
            }
            [$form, $answers, $err] = QuestionInput::parse([
                'type'          => $block['type'] ?? '',
                'question_text' => $block['question_text'] ?? '',
                'answers'       => $block['answers'] ?? [],
                'correct'       => $block['correct'] ?? [],
                'accepted'      => $block['accepted'] ?? '',
                'approved'      => ($block['approved'] ?? '') === '1',
            ]);
            $i = count($forms);
            $forms[] = $form;
            if ($err !== []) {
                $errors[$i] = $err;
            } else {
                $questions[] = ['type' => $form['type'], 'question_text' => $form['question_text'],
                                'answers' => $answers, 'approved' => $form['approved']];
            }
        }
        if (count($forms) > self::MAX_NEW_QUESTIONS) {
            $forms = array_slice($forms, 0, self::MAX_NEW_QUESTIONS);
            $errors = array_filter($errors, static fn (int $i): bool => $i < self::MAX_NEW_QUESTIONS, ARRAY_FILTER_USE_KEY);
            $errors[self::MAX_NEW_QUESTIONS - 1]['question_text'] = 'Na obrascu se može upisati najviše '
                . self::MAX_NEW_QUESTIONS . ' pitanja. Ostala dodajte nakon spremanja kviza.';
        }
        return [$forms, $questions, $errors];
    }

    /** @return array{0:array,1:array,2:array} podaci iz forme, podaci za bazu, greške */
    private function validate(?int $quizId): array
    {
        $form = [
            'title'              => post('title'),
            'category_id'        => post('category_id'),
            'summary'            => post('summary'),
            'keywords'           => post('keywords'),
            'content'            => post('content', false),
            'time_limit_minutes' => post('time_limit_minutes'),
            'available_from'     => post('available_from'),
            'available_until'    => post('available_until'),
            'single_attempt'     => post('single_attempt') === '1',
            'friends_only'       => post('friends_only') === '1',
        ];

        $v = new Validator($form);
        $v->required('title', 'Naslov')->length('title', 'Naslov', 3, 150)
          ->required('summary', 'Sažetak')->length('summary', 'Sažetak', 10, 300)
          ->length('keywords', 'Ključne riječi', 0, 255)
          ->length('content', 'Sadržaj', 0, 50000);
        $errors = $v->errors();

        $category = ctype_digit($form['category_id']) ? Category::find((int) $form['category_id']) : null;
        if ($category === null) {
            $errors['category_id'] = 'Odaberite kategoriju.';
        }

        $limit = null;
        if ($form['time_limit_minutes'] !== '') {
            $minutes = ctype_digit($form['time_limit_minutes']) ? (int) $form['time_limit_minutes'] : 0;
            if ($minutes < 1 || $minutes > 180) {
                $errors['time_limit_minutes'] = 'Vremensko ograničenje mora biti između 1 i 180 minuta.';
            } else {
                $limit = $minutes * 60;
            }
        }

        $from = $until = null;
        if ($form['available_from'] !== '' && ($from = $this->parseDateTime($form['available_from'])) === null) {
            $errors['available_from'] = 'Neispravan datum i vrijeme početka.';
        }
        if ($form['available_until'] !== '' && ($until = $this->parseDateTime($form['available_until'])) === null) {
            $errors['available_until'] = 'Neispravan datum i vrijeme završetka.';
        }
        if ($from !== null && $until !== null && $until <= $from) {
            $errors['available_until'] = 'Završetak mora biti nakon početka.';
        }

        // Sadržaj iz editora uvijek prolazi sanitizaciju (zaštita od XSS-a).
        $content = HtmlSanitizer::clean($form['content']);
        $content = trim(strip_tags($content)) === '' ? null : $content;

        $data = [
            'category_id'        => $category ? (int) $category['id'] : 0,
            'title'              => $form['title'],
            'summary'            => $form['summary'],
            'content'            => $content,
            'keywords'           => $form['keywords'] === '' ? null : $form['keywords'],
            'image_path'         => null,
            'available_from'     => $from,
            'available_until'    => $until,
            'time_limit_seconds' => $limit,
            'single_attempt'     => $form['single_attempt'],
            'friends_only'       => $form['friends_only'],
        ];
        return [$form, $data, $errors];
    }

    private function parseDateTime(string $value): ?string
    {
        $d = DateTime::createFromFormat('Y-m-d\TH:i', $value);
        return ($d && $d->format('Y-m-d\TH:i') === $value) ? $d->format('Y-m-d H:i:s') : null;
    }
}
