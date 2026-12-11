<section class="hero">
    <p class="hero-eyebrow">Kvizovi &middot; rang liste &middot; izazovi prijateljima</p>
    <h1>Kreiraj i rješavaj <span class="hero-accent">kvizove</span></h1>
    <p class="hero-lead">Kreatori objavljuju kvizove, a korisnici ih rješavaju i natječu se na rang listama.</p>
    <p class="hero-actions">
        <a class="btn btn-lg" href="<?= e(url('/kvizovi')) ?>">Pregledaj kvizove</a>
        <?php if (!\App\Core\Auth::check()): ?>
            <a class="btn btn-lg btn-ghost" href="<?= e(url('/registracija')) ?>">Registriraj se</a>
        <?php endif; ?>
    </p>
</section>

<?php if ($daily): ?>
    <section class="section daily">
        <?php $left = strtotime('tomorrow') - time(); ?>
        <div class="section-head">
            <h2>Kviz dana</h2>
            <p class="muted">Novi kviz dana za <strong><?= intdiv($left, 3600) ?> h <?= intdiv($left % 3600, 60) ?> min</strong> (u ponoć)</p>
        </div>
        <?php \App\Core\View::partial('quiz_card', ['quiz' => $daily, 'badge' => 'Danas', 'featured' => true]); ?>
    </section>
<?php endif; ?>

<section class="section">
    <div class="section-head">
        <h2>Najnoviji kvizovi</h2>
        <?php if ($latest !== []): ?><a class="more-link" href="<?= e(url('/kvizovi')) ?>">Svi kvizovi &rarr;</a><?php endif; ?>
    </div>
    <?php if ($latest === []): ?>
        <p class="muted">Još nema objavljenih kvizova.</p>
    <?php else: ?>
        <div class="quiz-grid">
            <?php foreach ($latest as $quiz): \App\Core\View::partial('quiz_card', ['quiz' => $quiz]); endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php if ($news !== []): ?>
<section class="section">
    <div class="section-head">
        <h2>Obavijesti</h2>
        <a class="more-link" href="<?= e(url('/obavijesti')) ?>">Sve obavijesti &rarr;</a>
    </div>
    <div class="grid-2 news-grid">
        <?php foreach ($news as $a): ?>
            <article class="card announcement">
                <p class="meta muted"><?= e(fmt_date($a['published_at'])) ?></p>
                <h3><a href="<?= e(url('/obavijesti/' . $a['id'])) ?>"><?= e($a['title']) ?></a></h3>
                <p><?= e(mb_strimwidth(trim(html_entity_decode(strip_tags($a['content']), ENT_QUOTES, 'UTF-8')), 0, 140, '…')) ?></p>
            </article>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
