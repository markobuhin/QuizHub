<?php
$pageScripts = [asset('js/question-form.js')];
$action = $isEdit
    ? url('/upravljanje/kvizovi/' . $quiz['id'] . '/pitanja/' . ($questionId ?? ''))
    : url('/upravljanje/kvizovi/' . $quiz['id'] . '/pitanja');
$err = static fn (string $k): string => isset($errors[$k]) ? '<p class="field-error">' . e($errors[$k]) . '</p>' : '';
$answers = array_pad($form['answers'], $rows, ['text' => '', 'correct' => false]);
?>
<h1><?= $isEdit ? 'Uredi pitanje' : 'Novo pitanje' ?></h1>
<p><a href="<?= e(url('/upravljanje/kvizovi/' . $quiz['id'] . '/uredi')) ?>">&larr; Natrag na kviz &quot;<?= e($quiz['title']) ?>&quot;</a></p>

<form method="post" action="<?= e($action) ?>" class="card" id="question-form" novalidate>
    <?= csrf_field() ?>

    <label for="type">Vrsta pitanja</label>
    <select id="type" name="type">
        <?php foreach (['single_choice', 'multiple_choice', 'fill_in'] as $t): ?>
            <option value="<?= e($t) ?>" <?= $form['type'] === $t ? 'selected' : '' ?>><?= e(question_type_label($t)) ?></option>
        <?php endforeach; ?>
    </select>
    <?= $err('type') ?>

    <label for="question_text">Tekst pitanja</label>
    <textarea id="question_text" name="question_text" rows="3" required maxlength="1000"><?= e($form['question_text']) ?></textarea>
    <?= $err('question_text') ?>

    <div id="choice-block">
        <p class="label-like">Ponuđeni odgovori (označite točne)</p>
        <?php foreach ($answers as $i => $a): ?>
            <div class="answer-row">
                <input type="checkbox" name="correct[]" value="<?= $i ?>" <?= $a['correct'] ? 'checked' : '' ?> aria-label="Točan odgovor <?= $i + 1 ?>">
                <input type="text" name="answers[]" value="<?= e($a['text']) ?>" maxlength="500" placeholder="Odgovor <?= $i + 1 ?>">
            </div>
        <?php endforeach; ?>
        <?= $err('answers') ?>
    </div>

    <div id="fillin-block">
        <label for="accepted">Prihvatljivi odgovori (jedan po retku; velika/mala slova se ne razlikuju)</label>
        <textarea id="accepted" name="accepted" rows="4"><?= e($form['accepted']) ?></textarea>
        <?= $err('accepted') ?>
    </div>

    <label class="check"><input type="checkbox" name="approved" value="1" <?= $form['approved'] ? 'checked' : '' ?>>
        Pitanje i odgovori su provjereni i odobreni</label>

    <button type="submit" class="btn">Spremi pitanje</button>
</form>
