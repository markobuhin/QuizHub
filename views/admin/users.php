<h1>Korisnici</h1>

<form method="get" action="<?= e(url('/admin/korisnici')) ?>" class="filter-bar">
    <div><label for="q">Pretraga (korisničko ime ili e-mail)</label>
        <input type="text" id="q" name="q" value="<?= e($q) ?>"></div>
    <div class="filter-actions"><button type="submit" class="btn">Traži</button>
        <?php if ($q !== ''): ?><a href="<?= e(url('/admin/korisnici')) ?>">Poništi</a><?php endif; ?></div>
</form>

<?php if ($users === []): ?>
    <div class="card empty"><p><strong>Nema rezultata.</strong></p></div>
<?php else: ?>
<div class="table-wrap">
<table class="table">
    <thead><tr><th>Korisnik</th><th>E-mail</th><th>Uloga</th><th>Status</th><th>Radnje</th></tr></thead>
    <tbody>
    <?php foreach ($users as $u): $self = (int) $u['id'] === \App\Core\Auth::id(); ?>
        <tr>
            <td><?= e($u['username']) ?><?= $self ? ' <span class="muted">(vi)</span>' : '' ?></td>
            <td><?= e($u['email']) ?></td>
            <td>
                <?php if ($self): ?>
                    <?= e($u['role_label']) ?>
                <?php else: ?>
                    <form method="post" action="<?= e(url('/admin/korisnici/' . $u['id'] . '/uloga')) ?>" class="inline-row">
                        <?= csrf_field() ?>
                        <select name="role" aria-label="Uloga">
                            <?php foreach ($roles as $r): ?>
                                <option value="<?= e($r['name']) ?>" <?= $r['name'] === $u['role'] ? 'selected' : '' ?>><?= e($r['label']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-small">Spremi</button>
                    </form>
                <?php endif; ?>
            </td>
            <td><?= $u['is_active'] ? '<span class="badge badge-ok">Aktivan</span>' : '<span class="badge badge-off">Deaktiviran</span>' ?></td>
            <td>
                <?php if (!$self): ?>
                    <form method="post" action="<?= e(url('/admin/korisnici/' . $u['id'] . '/aktivnost')) ?>" class="inline-form"
                          <?= $u['is_active'] ? 'data-confirm="Deaktivirati ovaj račun? Korisnik će odmah izgubiti pristup."' : '' ?>>
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-small <?= $u['is_active'] ? 'btn-danger' : 'btn-secondary' ?>">
                            <?= $u['is_active'] ? 'Deaktiviraj' : 'Aktiviraj' ?></button>
                    </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php \App\Core\View::partial('pagination', ['pager' => $pager]); ?>
<?php endif; ?>
