<div class="page-head">
    <h1>Moje obavijesti</h1>
    <?php if ($items !== []): ?>
        <form method="post" action="<?= e(url('/moje-obavijesti/obrisi')) ?>" class="inline-form" data-confirm="Obrisati sve obavijesti?">
            <?= csrf_field() ?><button type="submit" class="link-button danger">Obriši sve</button>
        </form>
    <?php endif; ?>
</div>

<?php if ($items === []): ?>
    <div class="card empty"><p>Nemate obavijesti. Ovdje će se pojaviti zahtjevi za prijateljstvo i novosti od vaših prijatelja.</p></div>
<?php else: ?>
    <ul class="notification-list">
        <?php foreach ($items as $n): ?>
            <li class="card notification<?= $n['is_read'] ? '' : ' unread' ?>">
                <?php if (!$n['is_read']): ?><span class="badge badge-accent">Novo</span><?php endif; ?>
                <?php if ($n['link']): ?>
                    <a href="<?= e(url($n['link'])) ?>"><?= e($n['message']) ?></a>
                <?php else: ?>
                    <?= e($n['message']) ?>
                <?php endif; ?>
                <span class="meta muted"><?= e(fmt_date($n['created_at'], 'd.m.Y. H:i')) ?></span>
                <form method="post" action="<?= e(url('/moje-obavijesti/' . $n['id'] . '/ukloni')) ?>" class="inline-form notification-dismiss">
                    <?= csrf_field() ?>
                    <input type="hidden" name="page" value="<?= (int) $pager['page'] ?>">
                    <button type="submit" class="dismiss-btn" title="Ukloni obavijest" aria-label="Ukloni obavijest: <?= e($n['message']) ?>">&times;</button>
                </form>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php \App\Core\View::partial('pagination', ['pager' => $pager]); ?>
<?php endif; ?>
