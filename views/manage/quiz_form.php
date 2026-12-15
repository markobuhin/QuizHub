<?php
$isEdit = $quiz !== null;
$action = $isEdit ? url('/upravljanje/kvizovi/' . $quiz['id']) : url('/upravljanje/kvizovi');
$pageStyles  = ['https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.snow.css'];
$pageScripts = ['https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.min.js', asset('js/editor.js')];
if (!$isEdit) {
    $pageScripts[] = asset('js/new-questions.js');
}
$err = static fn (string $k): string => isset($errors[$k]) ? '<p class="field-error">' . e($errors[$k]) . '</p>' : '';
?>
<div class="page-head">
    <h1><?= $isEdit ? 'Uredi kviz' : 'Novi kviz' ?></h1>
    <?php if ($isEdit): ?>
        <span class="badge badge-<?= e($quiz['status']) ?>"><?= e(status_label($quiz['status'])) ?></span>
    <?php endif; ?>
</div>
<p><a href="<?= e(url('/upravljanje/kvizovi')) ?>">&larr; Svi kvizovi</a></p>

<?php if ($isEdit): ?>
<section class="card actions-card">
    <a class="btn btn-secondary btn-small" href="<?= e(url('/kvizovi/' . $quiz['id'])) ?>">Pregled</a>
    <?php if ($quiz['status'] !== 'published'): ?>
        <form method="post" action="<?= e(url('/upravljanje/kvizovi/' . $quiz['id'] . '/objavi')) ?>" class="inline-form">
            <?= csrf_field() ?><button type="submit" class="btn btn-small">Objavi</button></form>
    <?php else: ?>
        <form method="post" action="<?= e(url('/upravljanje/kvizovi/' . $quiz['id'] . '/povuci')) ?>" class="inline-form"
              data-confirm="Povući kviz iz javnog prikaza?">
            <?= csrf_field() ?><button type="submit" class="btn btn-small btn-secondary">Povuci iz javnog prikaza</button></form>
    <?php endif; ?>
    <form method="post" action="<?= e(url('/upravljanje/kvizovi/' . $quiz['id'] . '/obrisi')) ?>" class="inline-form"
          data-confirm="Trajno obrisati kviz &quot;<?= e($quiz['title']) ?>&quot; i sva njegova pitanja?">
        <?= csrf_field() ?><button type="submit" class="btn btn-small btn-danger">Obriši kviz</button></form>
</section>
<?php \App\Core\View::partial('daily_box', ['quiz' => $quiz, 'dailyDays' => $dailyDays, 'dailyProposal' => $dailyProposal]); ?>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" enctype="multipart/form-data" class="card" novalidate>
    <?= csrf_field() ?>

    <label for="title">Naslov</label>
    <input type="text" id="title" name="title" value="<?= e($form['title']) ?>" required maxlength="150">
    <?= $err('title') ?>

    <label for="category_id">Kategorija</label>
    <select id="category_id" name="category_id" required>
        <option value="">Odaberite…</option>
        <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= $form['category_id'] === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <?= $err('category_id') ?>

    <label for="summary">Sažetak (10–300 znakova)</label>
    <textarea id="summary" name="summary" rows="3" required maxlength="300"><?= e($form['summary']) ?></textarea>
    <?= $err('summary') ?>

    <label for="content">Opis / sadržaj</label>
    <textarea id="content" name="content" rows="8"><?= e($form['content']) ?></textarea>
    <?= $err('content') ?>

    <label for="keywords">Ključne riječi (odvojene zarezom)</label>
    <input type="text" id="keywords" name="keywords" value="<?= e($form['keywords']) ?>" maxlength="255">
    <?= $err('keywords') ?>

    <label for="image">Slika (JPG, PNG ili WebP, najviše 2 MB)</label>
    <?php if ($isEdit && $quiz['image_path']): ?>
        <img class="quiz-image small" src="<?= e(url('/' . $quiz['image_path'])) ?>" alt="">
        <label class="check"><input type="checkbox" name="remove_image" value="1"> Ukloni trenutnu sliku</label>
    <?php endif; ?>
    <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp">
    <?= $err('image') ?>

    <fieldset>
        <legend>Vrijeme i raspored (neobavezno)</legend>
        <label for="time_limit_minutes">Vremensko ograničenje rješavanja (minute)</label>
        <input type="number" id="time_limit_minutes" name="time_limit_minutes" min="1" max="180" value="<?= e($form['time_limit_minutes']) ?>">
        <?= $err('time_limit_minutes') ?>

        <label for="available_from">Dostupan od</label>
        <input type="datetime-local" id="available_from" name="available_from" value="<?= e($form['available_from']) ?>">
        <?= $err('available_from') ?>

        <label for="available_until">Dostupan do</label>
        <input type="datetime-local" id="available_until" name="available_until" value="<?= e($form['available_until']) ?>">
        <?= $err('available_until') ?>

        <label class="check"><input type="checkbox" name="single_attempt" value="1" <?= !empty($form['single_attempt']) ? 'checked' : '' ?>>
            Kviz se može riješiti samo jednom</label>
        <p class="hint">Neobavezno. Svaki korisnik tada ima samo jedan pokušaj, a nakon njega vidi samo svoj rezultat.</p>

        <label class="check"><input type="checkbox" name="friends_only" value="1" <?= !empty($form['friends_only']) ? 'checked' : '' ?>>
            Kviz vide samo moji prijatelji</label>
        <p class="hint">Neobavezno. Kviz tada vide i rješavaju samo vaši prijatelji (i administrator); ne pojavljuje se u javnom popisu, API-ju ni kao kviz dana.</p>

    </fieldset>

    <?php if (!$isEdit): ?>
    <section class="new-questions" id="nova-pitanja" data-new-questions data-max="<?= (int) $maxNewQuestions ?>">
        <h2>Pitanja (neobavezno)</h2>
        <p class="hint">Pitanja možete upisati odmah, a možete ih dodati i kasnije ili uvesti iz Open Trivia DB.
            Prazna pitanja se ne spremaju. Kviz se sprema kao nacrt; objaviti se može kad ima pitanja i kad su sva odobrena.</p>
        <?= $err('questions') ?>

        <div data-question-list>
            <?php foreach ($newQuestions as $i => $q): ?>
                <?php \App\Core\View::partial('new_question', ['index' => $i, 'q' => $q, 'errs' => $questionErrors[$i] ?? [], 'rows' => $answerRows]); ?>
            <?php endforeach; ?>
        </div>

        <template data-question-template>
            <?php \App\Core\View::partial('new_question', ['index' => '__i__', 'q' => \App\Services\QuestionInput::emptyForm(), 'errs' => [], 'rows' => $answerRows]); ?>
        </template>
        <button type="button" class="btn btn-secondary btn-small" data-add-question hidden>+ Dodaj još jedno pitanje</button>
        <noscript><p class="hint">Bez JavaScripta možete ovdje upisati jedno pitanje, a ostala dodati nakon spremanja kviza.</p></noscript>
    </section>
    <?php endif; ?>

    <button type="submit" class="btn"><?= $isEdit ? 'Spremi promjene' : 'Stvori kviz' ?></button>
</form>

<?php if ($isEdit): ?>
<?php $total = count($questions); $approved = count(array_filter($questions, static fn ($q) => (int) $q['approved'] === 1)); ?>
<section class="card" id="pitanja" data-questions>
    <div class="page-head">
        <h2>Pitanja (<span data-approved-count><?= $approved ?></span>/<span data-total-count><?= $total ?></span> odobreno)</h2>
        <div>
            <a class="btn btn-small" href="<?= e(url('/upravljanje/kvizovi/' . $quiz['id'] . '/pitanja/novo')) ?>">+ Dodaj pitanje</a>
            <a class="btn btn-small btn-secondary" href="<?= e(url('/upravljanje/kvizovi/' . $quiz['id'] . '/uvoz')) ?>">Uvezi iz Open Trivia DB</a>
        </div>
    </div>

    <?php /* Traka za odobravanje prati scroll (sticky), pa je "Odobri odabrana" uvijek pri ruci.
             Alati su skriveni kad je sve odobreno (JavaScript ih ponovno prikaže ako se ukloni odobrenje). */ ?>
    <div class="approval-bar">
        <div class="approval-tools" data-approval-tools<?= $total > $approved ? '' : ' hidden' ?>>
            <form method="post" action="<?= e(url('/upravljanje/kvizovi/' . $quiz['id'] . '/odobri-odabrana')) ?>" id="bulk-approve" class="inline-form js-approval">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-small" data-bulk-button>Odobri odabrana<span data-selected-count></span></button>
            </form>
            <form method="post" action="<?= e(url('/upravljanje/kvizovi/' . $quiz['id'] . '/odobri-sva')) ?>" class="inline-form js-approval">
                <?= csrf_field() ?><button type="submit" class="btn btn-small btn-secondary">Odobri sva</button>
            </form>
            <span class="muted">Označite kvačicom pitanja koja želite odobriti.</span>
        </div>
        <p class="approval-status" role="status" aria-live="polite" data-approval-status></p>
    </div>

    <?php if ($questions === []): ?>
        <p class="muted">Kviz još nema pitanja.</p>
    <?php endif; ?>

    <?php foreach ($questions as $i => $q): $isApproved = (int) $q['approved'] === 1; ?>
        <div class="question-item" id="pitanje-<?= (int) $q['id'] ?>" data-question-id="<?= (int) $q['id'] ?>">
            <p class="meta">
                <label class="q-select"<?= $isApproved ? ' hidden' : '' ?>>
                    <input type="checkbox" name="ids[]" value="<?= (int) $q['id'] ?>" form="bulk-approve"<?= $isApproved ? ' disabled' : '' ?>>
                    <span class="sr-only">Odaberi pitanje <?= $i + 1 ?></span>
                </label>
                <strong><?= $i + 1 ?>.</strong>
                <span class="badge"><?= e(question_type_label($q['type'])) ?></span>
                <span class="badge <?= $isApproved ? 'badge-ok' : 'badge-warn' ?>" data-approval-badge><?= $isApproved ? 'Odobreno' : 'Čeka odobrenje' ?></span>
            </p>
            <p><?= e($q['question_text']) ?></p>
            <ul class="answer-list">
                <?php foreach ($q['answers'] as $a): ?>
                    <li class="<?= (int) $a['is_correct'] ? 'correct' : '' ?>"><?= e($a['answer_text']) ?><?= (int) $a['is_correct'] ? ' ✓' : '' ?></li>
                <?php endforeach; ?>
            </ul>
            <div class="inline-row">
                <a class="btn btn-small btn-secondary" href="<?= e(url('/upravljanje/kvizovi/' . $quiz['id'] . '/pitanja/' . $q['id'] . '/uredi')) ?>">Uredi</a>
                <form method="post" action="<?= e(url('/upravljanje/kvizovi/' . $quiz['id'] . '/pitanja/' . $q['id'] . '/odobri')) ?>" class="inline-form js-approval">
                    <?= csrf_field() ?>
                    <input type="hidden" name="approved" value="<?= $isApproved ? '0' : '1' ?>">
                    <button type="submit" class="btn btn-small btn-secondary"><?= $isApproved ? 'Ukloni odobrenje' : 'Odobri' ?></button>
                </form>
                <form method="post" action="<?= e(url('/upravljanje/kvizovi/' . $quiz['id'] . '/pitanja/' . $q['id'] . '/obrisi')) ?>" class="inline-form"
                      data-confirm="Obrisati ovo pitanje?">
                    <?= csrf_field() ?><button type="submit" class="btn btn-small btn-danger">Obriši</button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</section>
<?php endif; ?>
