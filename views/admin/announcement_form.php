<?php
$isEdit = $item !== null;
$action = $isEdit ? url('/admin/obavijesti/' . $item['id']) : url('/admin/obavijesti');
$pageStyles  = ['https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.snow.css'];
$pageScripts = ['https://cdn.jsdelivr.net/npm/quill@1.3.7/dist/quill.min.js', asset('js/editor.js')];
$err = static fn (string $k): string => isset($errors[$k]) ? '<p class="field-error">' . e($errors[$k]) . '</p>' : '';
?>
<div class="page-head">
    <h1><?= $isEdit ? 'Uredi obavijest' : 'Nova obavijest' ?></h1>
    <?php if ($isEdit): ?><span class="badge badge-<?= e($item['status']) ?>"><?= $item['status'] === 'published' ? 'Objavljeno' : 'Nacrt' ?></span><?php endif; ?>
</div>
<p><a href="<?= e(url('/admin/obavijesti')) ?>">&larr; Sve obavijesti</a></p>
<?php if ($isEdit): ?>
    <p class="muted">Autor: <?= e($item['author']) ?> &middot; izrađeno <?= e(fmt_date($item['created_at'], 'd.m.Y. H:i')) ?>
        &middot; zadnja izmjena <?= e(fmt_date($item['updated_at'], 'd.m.Y. H:i')) ?></p>
<?php endif; ?>

<form method="post" action="<?= e($action) ?>" class="card" novalidate>
    <?= csrf_field() ?>
    <label for="title">Naslov</label>
    <input type="text" id="title" name="title" value="<?= e($form['title']) ?>" required maxlength="150">
    <?= $err('title') ?>

    <label for="content">Sadržaj</label>
    <textarea id="content" name="content" rows="8"><?= e($form['content']) ?></textarea>
    <?= $err('content') ?>

    <label for="category_id">Kategorija (neobavezno)</label>
    <select id="category_id" name="category_id">
        <option value="">Općenito (bez kategorije)</option>
        <?php foreach ($categories as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= $form['category_id'] === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <?= $err('category_id') ?>

    <label for="quiz_id">Povezani kviz (neobavezno)</label>
    <select id="quiz_id" name="quiz_id">
        <option value="">Bez kviza</option>
        <?php foreach ($quizzes as $q): ?>
            <option value="<?= (int) $q['id'] ?>" <?= $form['quiz_id'] === (string) $q['id'] ? 'selected' : '' ?>><?= e($q['title']) ?></option>
        <?php endforeach; ?>
    </select>
    <?= $err('quiz_id') ?>

    <button type="submit" class="btn">Spremi</button>
    <?php if (!$isEdit): ?>
        <button type="submit" name="publish" value="1" class="btn btn-secondary">Spremi i objavi</button>
    <?php endif; ?>
</form>
