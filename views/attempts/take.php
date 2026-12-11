<?php /** @var array $attempt @var array $questions @var ?int $remaining */ ?>
<div class="page-head">
    <h1><?= e($attempt['quiz_title']) ?></h1>
    <?php if ($remaining !== null): ?>
        <div class="timer" id="quiz-timer" data-remaining="<?= (int) $remaining ?>" aria-live="polite">
            Preostalo vrijeme: <strong><?= sprintf('%d:%02d', intdiv($remaining, 60), $remaining % 60) ?></strong>
        </div>
    <?php endif; ?>
</div>

<form method="post" action="<?= e(url('/pokusaji/' . $attempt['id'])) ?>" id="quiz-form" class="card"
      data-confirm="Predati kviz? Nakon predaje odgovori se ne mogu mijenjati.">
    <?= csrf_field() ?>
    <?php foreach ($questions as $i => $q): $qid = (int) $q['id']; ?>
        <fieldset class="question">
            <legend>Pitanje <?= $i + 1 ?> od <?= count($questions) ?></legend>
            <p class="question-text"><?= e($q['question_text']) ?></p>
            <p class="hint"><?= e(question_type_label($q['type'])) ?></p>

            <?php if ($q['type'] === 'fill_in'): ?>
                <label for="q<?= $qid ?>" class="sr-only">Vaš odgovor</label>
                <input type="text" id="q<?= $qid ?>" name="q[<?= $qid ?>]" maxlength="500" autocomplete="off" placeholder="Upišite odgovor">
            <?php else: ?>
                <?php foreach ($q['answers'] as $a): $aid = (int) $a['id']; ?>
                    <label class="check option">
                        <?php if ($q['type'] === 'single_choice'): ?>
                            <input type="radio" name="q[<?= $qid ?>]" value="<?= $aid ?>">
                        <?php else: ?>
                            <input type="checkbox" name="q[<?= $qid ?>][]" value="<?= $aid ?>">
                        <?php endif; ?>
                        <?= e($a['answer_text']) ?>
                    </label>
                <?php endforeach; ?>
            <?php endif; ?>
        </fieldset>
    <?php endforeach; ?>

    <button type="submit" class="btn">Predaj kviz</button>
</form>
