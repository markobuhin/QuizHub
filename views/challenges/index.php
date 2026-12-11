<?php /** @var array $received @var array $sent @var array $finished @var int $userId */ ?>
<h1>Izazovi</h1>
<p class="muted">Riješite kviz pa na njegovoj stranici izazovite prijatelja. Pobjeđuje veća točnost, a uz jednaku točnost kraće vrijeme.</p>

<section class="card">
    <h2>Primljeni izazovi</h2>
    <?php if ($received === []): ?>
        <p class="muted">Nemate otvorenih izazova.</p>
    <?php else: ?>
        <ul class="plain-list">
            <?php foreach ($received as $c): ?>
                <li class="inline-row">
                    <span><strong><?= e($c['challenger']) ?></strong> vas izaziva na
                        <a href="<?= e(url('/kvizovi/' . $c['quiz_id'])) ?>"><?= e($c['quiz_title']) ?></a>
                        <span class="muted">(rezultat za pobijediti: <?= (int) $c['c1_score'] ?>/<?= (int) $c['c1_total'] ?><?= $c['c1_time'] !== null ? ', ' . e(fmt_duration((int) $c['c1_time'])) : '' ?>)</span></span>
                    <form method="post" action="<?= e(url('/kvizovi/' . $c['quiz_id'] . '/rjesavaj')) ?>" class="inline-form">
                        <?= csrf_field() ?><button type="submit" class="btn btn-small">Prihvati i riješi</button>
                    </form>
                    <form method="post" action="<?= e(url('/izazovi/' . $c['id'] . '/odbij')) ?>" class="inline-form">
                        <?= csrf_field() ?><button type="submit" class="link-button danger">Odbij</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<?php if ($sent !== []): ?>
<section class="card">
    <h2>Poslani izazovi (čekaju odgovor)</h2>
    <ul class="plain-list">
        <?php foreach ($sent as $c): ?>
            <li><strong><?= e($c['challenged']) ?></strong> &middot;
                <a href="<?= e(url('/kvizovi/' . $c['quiz_id'])) ?>"><?= e($c['quiz_title']) ?></a>
                <span class="muted">&middot; poslano <?= e(fmt_date($c['created_at'], 'd.m.Y.')) ?></span></li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<section class="card">
    <h2>Završeni izazovi</h2>
    <?php if ($finished === []): ?>
        <p class="muted">Još nema završenih izazova.</p>
    <?php else: ?>
        <?php foreach ($finished as $c):
            $mine = (int) $c['challenger_id'] === $userId ? 'challenger' : 'challenged';
            $w = $c['status'] === 'completed' ? \App\Models\Challenge::winner($c) : null;
            $label = $c['status'] === 'declined' ? ['Odbijeno', 'badge-off']
                : ($w === 'draw' ? ['Neriješeno', 'badge'] : ($w === $mine ? ['Pobjeda', 'badge-ok'] : ['Poraz', 'badge-warn']));
        ?>
            <div class="challenge-item">
                <p class="meta">
                    <span class="badge <?= $label[1] ?>"><?= $label[0] ?></span>
                    <a href="<?= e(url('/kvizovi/' . $c['quiz_id'])) ?>"><strong><?= e($c['quiz_title']) ?></strong></a>
                    <span class="muted">&middot; <?= e($c['challenger']) ?> protiv <?= e($c['challenged']) ?>
                        &middot; <?= e(fmt_date($c['completed_at'] ?? $c['created_at'], 'd.m.Y.')) ?></span>
                </p>
                <?php if ($c['status'] === 'completed'): \App\Core\View::partial('challenge_compare', ['c' => $c]); endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
