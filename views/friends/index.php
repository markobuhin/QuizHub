<h1>Prijatelji</h1>
<p class="muted">Kad prijatelj postane kreator ili objavi novi kviz, dobit ćete obavijest u zvoncu 🔔 u zaglavlju (<a href="<?= e(url('/moje-obavijesti')) ?>">sve obavijesti</a>).</p>

<form method="post" action="<?= e(url('/prijatelji')) ?>" class="card filter-bar">
    <?= csrf_field() ?>
    <div>
        <label for="username">Dodaj prijatelja (korisničko ime)</label>
        <input type="text" id="username" name="username" required maxlength="50" placeholder="npr. kreator">
    </div>
    <div class="filter-actions"><button type="submit" class="btn">Pošalji zahtjev</button></div>
</form>

<?php if ($incoming !== []): ?>
<section class="card">
    <h2>Primljeni zahtjevi</h2>
    <ul class="plain-list">
        <?php foreach ($incoming as $r): ?>
            <li class="inline-row">
                <strong><?= e($r['username']) ?></strong> <span class="muted"><?= e(fmt_date($r['created_at'], 'd.m.Y.')) ?></span>
                <form method="post" action="<?= e(url('/prijatelji/' . $r['id'] . '/prihvati')) ?>" class="inline-form">
                    <?= csrf_field() ?><button type="submit" class="btn btn-small">Prihvati</button>
                </form>
                <form method="post" action="<?= e(url('/prijatelji/' . $r['id'] . '/ukloni')) ?>" class="inline-form">
                    <?= csrf_field() ?><button type="submit" class="link-button danger">Odbij</button>
                </form>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>

<section class="card">
    <h2>Moji prijatelji (<?= count($friends) ?>)</h2>
    <?php if ($friends === []): ?>
        <p class="muted">Još nemate prijatelja. Pošaljite zahtjev preko obrasca iznad.</p>
    <?php else: ?>
        <ul class="plain-list">
            <?php foreach ($friends as $f): ?>
                <li class="inline-row">
                    <strong><?= e($f['username']) ?></strong> <span class="badge"><?= e($f['role_label']) ?></span>
                    <form method="post" action="<?= e(url('/prijatelji/' . $f['id'] . '/ukloni')) ?>" class="inline-form"
                          data-confirm="Ukloniti <?= e($f['username']) ?> iz prijatelja?">
                        <?= csrf_field() ?><button type="submit" class="link-button danger">Ukloni</button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<?php if ($outgoing !== []): ?>
<section class="card">
    <h2>Poslani zahtjevi (čekaju odgovor)</h2>
    <ul class="plain-list">
        <?php foreach ($outgoing as $r): ?>
            <li class="inline-row">
                <?= e($r['username']) ?> <span class="muted"><?= e(fmt_date($r['created_at'], 'd.m.Y.')) ?></span>
                <form method="post" action="<?= e(url('/prijatelji/' . $r['id'] . '/ukloni')) ?>" class="inline-form">
                    <?= csrf_field() ?><button type="submit" class="link-button">Povuci</button>
                </form>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
