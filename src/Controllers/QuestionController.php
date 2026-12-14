<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\View;
use App\Models\Question;
use App\Services\QuestionInput;

/** Pitanja unutar kviza (samo autor kviza ili administrator). */
final class QuestionController extends Controller
{

    public function create(string $id): void
    {
        $quiz = $this->manageableQuiz($id);
        $this->renderForm($quiz, null, $this->emptyForm(), []);
    }

    public function store(string $id): void
    {
        $quiz = $this->manageableQuiz($id);
        [$form, $answers, $errors] = $this->parse();

        if ($errors !== []) {
            http_response_code(422);
            $this->renderForm($quiz, null, $form, $errors);
            return;
        }
        Question::create((int) $quiz['id'], $form['type'], $form['question_text'], $answers, $form['approved']);
        $this->back('success', 'Pitanje je dodano.', "/upravljanje/kvizovi/{$quiz['id']}/uredi");
    }

    public function edit(string $id, string $qid): void
    {
        $quiz = $this->manageableQuiz($id);
        $question = $this->questionOf($quiz, $qid);
        $this->renderForm($quiz, $question, $this->formFromQuestion($question), []);
    }

    public function update(string $id, string $qid): void
    {
        $quiz = $this->manageableQuiz($id);
        $question = $this->questionOf($quiz, $qid);
        [$form, $answers, $errors] = $this->parse();

        if ($errors !== []) {
            http_response_code(422);
            $this->renderForm($quiz, $question, $form, $errors);
            return;
        }
        Question::update((int) $question['id'], $form['type'], $form['question_text'], $answers, $form['approved']);
        $this->back('success', 'Pitanje je spremljeno.', "/upravljanje/kvizovi/{$quiz['id']}/uredi");
    }

    public function setApproval(string $id, string $qid): void
    {
        $quiz = $this->manageableQuiz($id);
        $question = $this->questionOf($quiz, $qid);
        $approve = post('approved') === '1';
        Question::setApproved((int) $question['id'], $approve);
        $this->approvalDone($quiz, $approve ? 'Pitanje je odobreno.' : 'Odobrenje je uklonjeno.', '#pitanje-' . $question['id']);
    }

    public function approveAll(string $id): void
    {
        $quiz = $this->manageableQuiz($id);
        Question::approveAll((int) $quiz['id']);
        $this->approvalDone($quiz, 'Sva pitanja su odobrena.', '#pitanja');
    }

    /** "Odobri odabrana": pitanja označena kvačicama (ids[]). */
    public function approveSelected(string $id): void
    {
        $quiz = $this->manageableQuiz($id);
        $ids = array_map('intval', array_filter(post_array('ids'), 'ctype_digit'));
        if ($ids === []) {
            if ($this->isFetch()) {
                $this->json(['error' => 'Niste odabrali nijedno pitanje.'], 422);
            }
            $this->back('error', 'Niste odabrali nijedno pitanje.', "/upravljanje/kvizovi/{$quiz['id']}/uredi#pitanja");
        }
        $n = Question::approveMany((int) $quiz['id'], $ids);
        $message = match (true) {
            $n === 0 => 'Odabrana pitanja su već bila odobrena.',
            $n === 1 => 'Odabrano pitanje je odobreno.',
            default  => "Odobreno pitanja: $n.",
        };
        $this->approvalDone($quiz, $message, '#pitanja');
    }

    public function destroy(string $id, string $qid): void
    {
        $quiz = $this->manageableQuiz($id);
        $question = $this->questionOf($quiz, $qid);
        Question::delete((int) $question['id']);
        $this->back('success', 'Pitanje je obrisano.', "/upravljanje/kvizovi/{$quiz['id']}/uredi");
    }

    // ---------- pomoćne metode ----------

    /**
     * Nakon promjene odobrenja: iz JavaScripta (bez osvježavanja) vrati JSON s novim stanjem,
     * bez JavaScripta vrati korisnika na isto mjesto stranice (sidro #pitanje-N / #pitanja).
     */
    private function approvalDone(array $quiz, string $message, string $anchor): never
    {
        if ($this->isFetch()) {
            $this->json([
                'message'  => $message,
                'approved' => Question::approvedIds((int) $quiz['id']),
                'counts'   => Question::counts((int) $quiz['id']),
            ]);
        }
        $this->back('success', $message, "/upravljanje/kvizovi/{$quiz['id']}/uredi$anchor");
    }

    private function json(array $data, int $status = 200): never
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** Pitanje mora pripadati upravo ovom kvizu (sprječava uređivanje tuđih pitanja preko krivog URL-a). */
    private function questionOf(array $quiz, string $rawQid): array
    {
        $question = Question::find($this->id($rawQid));
        if ($question === null || (int) $question['quiz_id'] !== (int) $quiz['id']) {
            $this->notFound();
        }
        return $question;
    }

    private function renderForm(array $quiz, ?array $question, array $form, array $errors): void
    {
        View::render('manage/question_form', [
            'title'  => $question ? 'Uredi pitanje' : 'Novo pitanje',
            'quiz'   => $quiz,
            'form'   => $form,
            'errors' => $errors,
            'isEdit' => $question !== null,
            'questionId' => $question['id'] ?? null,
            'rows'   => QuestionInput::ANSWER_ROWS,
        ]);
    }

    private function emptyForm(): array
    {
        return QuestionInput::emptyForm();
    }

    private function formFromQuestion(array $q): array
    {
        $form = ['type' => $q['type'], 'question_text' => $q['question_text'], 'answers' => [], 'accepted' => '', 'approved' => (bool) $q['approved']];
        if ($q['type'] === 'fill_in') {
            $form['accepted'] = implode("\n", array_column($q['answers'], 'answer_text'));
        } else {
            foreach ($q['answers'] as $a) {
                $form['answers'][] = ['text' => $a['answer_text'], 'correct' => (bool) $a['is_correct']];
            }
        }
        return $form;
    }

    /** @return array{0:array,1:list<array{text:string,correct:bool}>,2:array} forma, odgovori za bazu, greške */
    private function parse(): array
    {
        return QuestionInput::parse([
            'type'          => post('type'),
            'question_text' => post('question_text'),
            'answers'       => post_array('answers'),
            'correct'       => post_array('correct'),
            'accepted'      => is_string($_POST['accepted'] ?? null) ? $_POST['accepted'] : '',
            'approved'      => post('approved') === '1',
        ]);
    }
}
