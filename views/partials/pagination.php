<?php /** @var array $pager */ ?>
<?php if ($pager['pages'] > 1): ?>
    <nav class="pagination" aria-label="Straničenje">
        <?php if ($pager['page'] > 1): ?>
            <a href="<?= e(page_url($pager['page'] - 1)) ?>" rel="prev">&laquo; Prethodna</a>
        <?php endif; ?>
        <?php for ($p = 1; $p <= $pager['pages']; $p++): ?>
            <?php if ($p === $pager['page']): ?>
                <span class="current" aria-current="page"><?= $p ?></span>
            <?php else: ?>
                <a href="<?= e(page_url($p)) ?>"><?= $p ?></a>
            <?php endif; ?>
        <?php endfor; ?>
        <?php if ($pager['page'] < $pager['pages']): ?>
            <a href="<?= e(page_url($pager['page'] + 1)) ?>" rel="next">Sljedeća &raquo;</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
