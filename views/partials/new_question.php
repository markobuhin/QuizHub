<?php
/**
 * Jedan blok pitanja na obrascu "Novi kviz".
 * @var string|int $index  indeks u questions[...] (u predlošku za JavaScript je "__i__")
 * @var array      $q      forma pitanja (type, question_text, answers, accepted, approved)
 * @var array      $errs   greške za ovo pitanje
 * @var int        $rows   broj redaka za ponuđene odgovore
 */
$name = static fn (string $field): string => "questions[$index][$field]";
$id = static fn (string $field): string => "q-$index-$field";
$err = static fn (string $k): string => isset($errs[$k]) ? '<p class="field-error">' . e($errs[$k]) . '</p>' : '';
$answers = array_pad($q['answers'], $rows, ['text' => '', 'correct' => false]);
?>
<fieldset class="new-question" data-question>
    <legend>Pitanje <span data-question-number><?= is_int($index) ? $index + 1 : '' ?></span></legend>
    <button type="button" class="btn btn-small btn-secondary new-question-remove" data-remove-question hidden>Ukloni pitanje</button>

    <label for="<?= e($id('type')) ?>">Vrsta pitanja</label>
    <select id="<?= e($id('type')) ?>" name="<?= e($name('type')) ?>" data-question-type>
        <?php foreach (\App\Services\QuestionInput::TYPES as $t): ?>
            <option value="<?= e($t) ?>" <?= $q['type'] === $t ? 'selected' : '' ?>><?= e(question_type_label($t)) ?></option>
        <?php endforeach; ?>
    </select>
    <?= $err('type') ?>

    <label for="<?= e($id('text')) ?>">Tekst pitanja</label>
    <textarea id="<?= e($id('text')) ?>" name="<?= e($name('question_text')) ?>" rows="2" maxlength="1000"><?= e($q['question_text']) ?></textarea>
    <?= $err('question_text') ?>

    <div data-choice-block>
        <p class="label-like">Ponuđeni odgovori (označite točne)</p>
        <?php foreach ($answers as $i => $a): ?>
            <div class="answer-row">
                <input type="checkbox" name="<?= e($name('correct')) ?>[]" value="<?= $i ?>" <?= $a['correct'] ? 'checked' : '' ?> aria-label="Točan odgovor <?= $i + 1 ?>">
                <input type="text" name="<?= e($name('answers')) ?>[]" value="<?= e($a['text']) ?>" maxlength="500" placeholder="Odgovor <?= $i + 1 ?>">
            </div>
        <?php endforeach; ?>
        <?= $err('answers') ?>
    </div>

    <div data-fillin-block>
        <label for="<?= e($id('accepted')) ?>">Prihvatljivi odgovori (jedan po retku; velika/mala slova se ne razlikuju)</label>
        <textarea id="<?= e($id('accepted')) ?>" name="<?= e($name('accepted')) ?>" rows="3"><?= e($q['accepted']) ?></textarea>
        <?= $err('accepted') ?>
    </div>

    <label class="check"><input type="checkbox" name="<?= e($name('approved')) ?>" value="1" <?= $q['approved'] ? 'checked' : '' ?>>
        Pitanje i odgovori su provjereni i odobreni</label>
</fieldset>
