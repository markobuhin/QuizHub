<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Flash;
use App\Core\View;
use App\Models\Question;
use App\Services\ExternalServiceException;
use App\Services\OpenTriviaClient;

/**
 * Uvoz pitanja iz vanjskog servisa Open Trivia DB.
 * Uvezena pitanja se spremaju kao NEODOBRENA: kreator ih mora pregledati (i po želji prevesti) prije objave.
 */
final class TriviaImportController extends Controller
{
    private const DIFFICULTIES = ['easy' => 'Lako', 'medium' => 'Srednje', 'hard' => 'Teško'];

    public function form(string $id): void
    {
        $quiz = $this->manageableQuiz($id);
        $this->render($quiz, ['amount' => '5', 'category' => '', 'difficulty' => ''], []);
    }

    public function import(string $id): void
    {
        $quiz = $this->manageableQuiz($id);
        $form = ['amount' => post('amount'), 'category' => post('category'), 'difficulty' => post('difficulty')];

        $errors = [];
        $amount = ctype_digit($form['amount']) ? (int) $form['amount'] : 0;
        if ($amount < 1 || $amount > 20) {
            $errors['amount'] = 'Broj pitanja mora biti između 1 i 20.';
        }
        $category = null;
        if ($form['category'] !== '') {
            if (!ctype_digit($form['category'])) {
                $errors['category'] = 'Neispravna kategorija.';
            } else {
                $category = (int) $form['category'];
            }
        }
        $difficulty = $form['difficulty'] === '' ? null : $form['difficulty'];
        if ($difficulty !== null && !isset(self::DIFFICULTIES[$difficulty])) {
            $errors['difficulty'] = 'Neispravna težina.';
        }
        if ($errors !== []) {
            http_response_code(422);
            $this->render($quiz, $form, $errors);
            return;
        }

        try {
            $questions = (new OpenTriviaClient())->questions($amount, $category, $difficulty);
        } catch (ExternalServiceException $e) {
            http_response_code(502);
            $this->render($quiz, $form, ['service' => $e->getMessage()]);
            return;
        }

        $imported = Question::createMany((int) $quiz['id'], 'single_choice', $questions, false);
        $skipped = count($questions) - $imported;
        $message = "Uvezeno pitanja: $imported" . ($skipped > 0 ? " (preskočeno duplikata: $skipped)" : '')
            . '. Pregledajte ih i odobrite prije objave.';
        Flash::add($imported > 0 ? 'success' : 'warning', $message);
        redirect('/upravljanje/kvizovi/' . $quiz['id'] . '/uredi');
    }

    private function render(array $quiz, array $form, array $errors): void
    {
        $client = new OpenTriviaClient();
        $categories = null;
        $categoryError = null;
        try {
            $categories = $client->categories();
        } catch (ExternalServiceException $e) {
            $categoryError = $e->getMessage();
        }

        View::render('manage/trivia_import', [
            'title'         => 'Uvoz pitanja',
            'quiz'          => $quiz,
            'form'          => $form,
            'errors'        => $errors,
            'categories'    => $categories,
            'categoryError' => $categoryError,
            'difficulties'  => self::DIFFICULTIES,
            'mock'          => $client->isMock(),
        ]);
    }
}
