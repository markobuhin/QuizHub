<h1>Kvizovi</h1>

<form method="get" action="<?= e(url('/kvizovi')) ?>" class="filter-bar">
    <div>
        <label for="q">Pretraga</label>
        <input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="npr. rim, planeti, gradovi">
    </div>
    <div>
        <label for="kategorija">Kategorija</label>
        <select id="kategorija" name="kategorija">
            <option value="">Sve kategorije</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= $categoryId === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="sort">Poredaj</label>
        <select id="sort" name="sort">
            <?php foreach (['najnoviji' => 'Najnoviji', 'ocjena' => 'Najbolje ocijenjeni', 'popularni' => 'Najpopularniji'] as $key => $label): ?>
                <option value="<?= e($key) ?>" <?= $sort === $key ? 'selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php if (\App\Core\Auth::check()): ?>
    <div class="filter-check">
        <label class="check"><input type="checkbox" name="prijatelji" value="1" <?= $friendsFirst ? 'checked' : '' ?>> Prijatelji prvo</label>
    </div>
    <?php endif; ?>
    <div class="filter-actions">
        <button type="submit" class="btn">Traži</button>
        <?php if ($q !== '' || $categoryId !== null || $sort !== 'najnoviji' || $friendsFirst): ?><a href="<?= e(url('/kvizovi')) ?>">Poništi</a><?php endif; ?>
    </div>
</form>
<?php if ($friendsFirst && !$hasFriends): ?>
    <p class="hint">Još nemate prijatelja, pa je redoslijed isti kao inače. <a href="<?= e(url('/prijatelji')) ?>">Dodajte prijatelje.</a></p>
<?php endif; ?>

<div id="quiz-results" data-api="<?= e(url('/api/v1/kvizovi')) ?>" data-base="<?= e(url('/kvizovi')) ?>"<?= !empty($privateVisible) ? ' data-server="1"' : '' ?> aria-live="polite">
<p class="muted">Pronađeno kvizova: <span id="quiz-total"><?= (int) $pager['total'] ?></span></p>

<?php if ($quizzes === []): ?>
    <div class="card empty">
        <p><strong>Nema rezultata.</strong>
        <?= ($q !== '' || $categoryId !== null) ? 'Pokušajte s drugim ključnim riječima ili kategorijom.' : 'Još nema objavljenih kvizova.' ?></p>
    </div>
<?php else: ?>
    <div class="quiz-grid">
        <?php foreach ($quizzes as $quiz): \App\Core\View::partial('quiz_card', ['quiz' => $quiz, 'badge' => $quiz['by_friend'] ? 'Od prijatelja' : null]); endforeach; ?>
    </div>
    <?php \App\Core\View::partial('pagination', ['pager' => $pager]); ?>
<?php endif; ?>
</div>
