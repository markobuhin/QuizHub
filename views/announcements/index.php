<h1>Obavijesti</h1>

<form method="get" action="<?= e(url('/obavijesti')) ?>" class="filter-bar">
    <div>
        <label for="q">Pretraga</label>
        <input type="text" id="q" name="q" value="<?= e($q) ?>" placeholder="naslov ili sadržaj">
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
    <div class="filter-actions">
        <button type="submit" class="btn">Traži</button>
        <?php if ($q !== '' || $categoryId !== null): ?><a href="<?= e(url('/obavijesti')) ?>">Poništi</a><?php endif; ?>
    </div>
</form>

<p class="muted">Pronađeno obavijesti: <?= (int) $pager['total'] ?></p>

<?php if ($items === []): ?>
    <div class="card empty">
        <p><strong>Nema rezultata.</strong>
        <?= ($q !== '' || $categoryId !== null) ? 'Pokušajte s drugim ključnim riječima ili kategorijom.' : 'Trenutno nema objavljenih obavijesti.' ?></p>
    </div>
<?php else: ?>
    <?php foreach ($items as $a): ?>
        <article class="card announcement">
            <p class="meta muted">
                <?= e(fmt_date($a['published_at'], 'd.m.Y. H:i')) ?> &middot; <?= e($a['author']) ?>
                <?php if ($a['category']): ?>
                    &middot; <a href="<?= e(url('/obavijesti?kategorija=' . $a['category_id'])) ?>"><?= e($a['category']) ?></a>
                <?php endif; ?>
            </p>
            <h2><a href="<?= e(url('/obavijesti/' . $a['id'])) ?>"><?= e($a['title']) ?></a></h2>
            <p><?= e(mb_strimwidth(trim(html_entity_decode(strip_tags($a['content']), ENT_QUOTES, 'UTF-8')), 0, 220, '…')) ?></p>
        </article>
    <?php endforeach; ?>
    <?php \App\Core\View::partial('pagination', ['pager' => $pager]); ?>
<?php endif; ?>
