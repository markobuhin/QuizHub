<?php /** @var array $quiz @var array $form @var array $errors @var ?array $categories */ ?>
<p><a href="<?= e(url('/upravljanje/kvizovi/' . $quiz['id'] . '/uredi')) ?>">&larr; Natrag na kviz</a></p>
<h1>Uvoz pitanja: <?= e($quiz['title']) ?></h1>

<p class="muted">Pitanja se dohvaćaju iz vanjskog servisa <a href="https://opentdb.com" rel="noopener" target="_blank">Open Trivia DB</a>
    (pitanja su na engleskom). Uvezena pitanja spremaju se kao <strong>neodobrena</strong>. Prije objave ih pregledajte,
    po želji prevedite i odobrite.</p>

<?php if ($mock): ?>
    <div class="alert alert-warning"><strong>Testni način:</strong> uključen je simulirani kvar servisa (TRIVIA_MOCK u .env).</div>
<?php endif; ?>

<?php if (isset($errors['service'])): ?>
    <div class="alert alert-error" role="alert"><?= e($errors['service']) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('/upravljanje/kvizovi/' . $quiz['id'] . '/uvoz')) ?>" class="card" novalidate>
    <?= csrf_field() ?>

    <label for="amount">Broj pitanja (1–20)</label>
    <input type="number" id="amount" name="amount" min="1" max="20" value="<?= e($form['amount']) ?>" required>
    <?php if (isset($errors['amount'])): ?><p class="field-error"><?= e($errors['amount']) ?></p><?php endif; ?>

    <label for="category">Kategorija servisa</label>
    <select id="category" name="category">
        <option value="">Bilo koja</option>
        <?php foreach ($categories['items'] ?? [] as $c): ?>
            <option value="<?= (int) $c['id'] ?>" <?= $form['category'] === (string) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
    </select>
    <?php if (isset($errors['category'])): ?><p class="field-error"><?= e($errors['category']) ?></p><?php endif; ?>
    <?php if ($categoryError !== null): ?>
        <p class="field-error">Popis kategorija nije dostupan: <?= e($categoryError) ?> Možete uvesti pitanja iz bilo koje kategorije.</p>
    <?php elseif ($categories !== null): ?>
        <p class="hint">
            Popis kategorija dohvaćen: <?= e(date('d.m.Y. H:i', $categories['fetched_at'])) ?>
            <?php if ($categories['stale']): ?><strong>(servis trenutno ne odgovara, prikazani su spremljeni podaci)</strong><?php endif; ?>
        </p>
    <?php endif; ?>

    <label for="difficulty">Težina</label>
    <select id="difficulty" name="difficulty">
        <option value="">Bilo koja</option>
        <?php foreach ($difficulties as $value => $label): ?>
            <option value="<?= e($value) ?>" <?= $form['difficulty'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
    </select>
    <?php if (isset($errors['difficulty'])): ?><p class="field-error"><?= e($errors['difficulty']) ?></p><?php endif; ?>

    <button type="submit" class="btn">Dohvati i uvezi pitanja</button>
</form>
