<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Provjera unosa jednog pitanja (vrsta, tekst, ponuđeni ili prihvatljivi odgovori).
 * Isto pravilo koristi obrazac "Novo pitanje" i blok pitanja na obrascu "Novi kviz".
 */
final class QuestionInput
{
    public const TYPES = ['single_choice', 'multiple_choice', 'fill_in'];
    public const ANSWER_ROWS = 6;

    /** Prazan obrazac pitanja (novo pitanje je zadano označeno kao odobreno: kreator ga je sam napisao). */
    public static function emptyForm(): array
    {
        return ['type' => 'single_choice', 'question_text' => '', 'answers' => [], 'accepted' => '', 'approved' => true];
    }

    /** Je li blok pitanja potpuno prazan (takav se na obrascu kviza preskače). */
    public static function isBlank(array $in): bool
    {
        $texts = is_array($in['answers'] ?? null) ? $in['answers'] : [];
        $filled = array_filter($texts, static fn ($t) => is_string($t) && trim($t) !== '');
        return trim(self::str($in['question_text'] ?? '')) === '' && $filled === []
            && trim(self::str($in['accepted'] ?? '')) === '';
    }

    /**
     * @param array{type?:mixed, question_text?:mixed, answers?:mixed, correct?:mixed, accepted?:mixed, approved?:mixed} $in
     * @return array{0:array,1:list<array{text:string,correct:bool}>,2:array<string,string>} forma, odgovori za bazu, greške
     */
    public static function parse(array $in): array
    {
        $type = self::str($in['type'] ?? '');
        $text = trim(self::str($in['question_text'] ?? ''));
        $form = [
            'type'          => in_array($type, self::TYPES, true) ? $type : 'single_choice',
            'question_text' => $text,
            'answers'       => [],
            'accepted'      => self::str($in['accepted'] ?? ''),
            'approved'      => ($in['approved'] ?? false) === true,
        ];
        $errors = [];
        $answers = [];

        if (!in_array($type, self::TYPES, true)) {
            $errors['type'] = 'Odaberite vrstu pitanja.';
        }
        if ($text === '' || mb_strlen($text) > 1000) {
            $errors['question_text'] = 'Tekst pitanja je obavezan (najviše 1000 znakova).';
        }

        if ($type === 'fill_in') {
            $seen = [];
            foreach (preg_split('/\R/', $form['accepted']) ?: [] as $line) {
                $line = trim($line);
                $key = mb_strtolower($line);
                if ($line === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $answers[] = ['text' => $line, 'correct' => true];
            }
            if ($answers === []) {
                $errors['accepted'] = 'Unesite barem jedan prihvatljiv odgovor.';
            } elseif (count($answers) > 10) {
                $errors['accepted'] = 'Najviše 10 prihvatljivih odgovora.';
            } elseif (max(array_map(static fn ($a) => mb_strlen($a['text']), $answers)) > 500) {
                $errors['accepted'] = 'Svaki odgovor može imati najviše 500 znakova.';
            }
        } elseif (in_array($type, self::TYPES, true)) {
            $texts = self::strings($in['answers'] ?? []);
            $correct = self::strings($in['correct'] ?? []);
            foreach ($texts as $i => $t) {
                $t = trim($t);
                $isCorrect = in_array((string) $i, $correct, true);
                $form['answers'][] = ['text' => $t, 'correct' => $isCorrect];
                if ($t !== '') {
                    $answers[] = ['text' => $t, 'correct' => $isCorrect];
                }
            }
            $right = count(array_filter($answers, static fn ($a) => $a['correct']));

            if (count($answers) < 2 || count($answers) > self::ANSWER_ROWS) {
                $errors['answers'] = 'Unesite između 2 i ' . self::ANSWER_ROWS . ' ponuđenih odgovora.';
            } elseif (max(array_map(static fn ($a) => mb_strlen($a['text']), $answers)) > 500) {
                $errors['answers'] = 'Svaki odgovor može imati najviše 500 znakova.';
            } elseif ($type === 'single_choice' && $right !== 1) {
                $errors['answers'] = 'Kod pitanja s jednim točnim odgovorom označite točno jedan odgovor.';
            } elseif ($type === 'multiple_choice' && ($right < 1 || $right === count($answers))) {
                $errors['answers'] = 'Označite barem jedan točan odgovor, ali ne sve (inače pitanje nema smisla).';
            }
        }
        return [$form, $answers, $errors];
    }

    private static function str(mixed $v): string
    {
        return is_string($v) ? $v : '';
    }

    /** @return array<int|string,string> */
    private static function strings(mixed $v): array
    {
        return is_array($v) ? array_map(static fn ($x) => is_string($x) ? $x : '', $v) : [];
    }
}
