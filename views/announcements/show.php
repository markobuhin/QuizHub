<?php if ($item['status'] !== 'published'): ?>
    <div class="alert alert-warning">Pregled: ova obavijest je nacrt i nije javno vidljiva.</div>
<?php endif; ?>
<article class="card">
    <p class="meta muted"><?= $item['published_at'] ? e(fmt_date($item['published_at'], 'd.m.Y. H:i')) . ' &middot; ' : '' ?><?= e($item['author']) ?>
        <?php if ($item['category']): ?>
            &middot; <a href="<?= e(url('/obavijesti?kategorija=' . $item['category_id'])) ?>"><?= e($item['category']) ?></a>
        <?php endif; ?>
    </p>
    <h1><?= e($item['title']) ?></h1>
    <div class="rich-text"><?= $item['content'] /* sanitizirano pri spremanju (HtmlSanitizer) */ ?></div>
    <?php if ($item['quiz_id'] && $item['quiz_status'] === 'published'): ?>
        <p><a class="btn" href="<?= e(url('/kvizovi/' . $item['quiz_id'])) ?>">Otvori kviz: <?= e($item['quiz_title']) ?></a></p>
    <?php endif; ?>
</article>
<p><a href="<?= e(url('/obavijesti')) ?>">&larr; Sve obavijesti</a></p>
