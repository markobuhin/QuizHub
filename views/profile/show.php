<?php $u = \App\Core\Auth::user(); ?>
<h1>Moj profil</h1>
<p class="muted">Uloga: <strong><?= e($u['role_label']) ?></strong> &middot; član od <?= e(date('d.m.Y.', strtotime($u['created_at']))) ?></p>

<div class="grid-2">
    <section class="card">
        <h2>Podaci računa</h2>
        <form method="post" action="<?= e(url('/profil')) ?>" novalidate>
            <?= csrf_field() ?>
            <label for="username">Korisničko ime</label>
            <input type="text" id="username" name="username" value="<?= e($old['username'] ?? $u['username']) ?>" required>
            <?php if (isset($profileErrors['username'])): ?><p class="field-error"><?= e($profileErrors['username']) ?></p><?php endif; ?>

            <label for="email">E-mail</label>
            <input type="email" id="email" name="email" value="<?= e($old['email'] ?? $u['email']) ?>" required>
            <?php if (isset($profileErrors['email'])): ?><p class="field-error"><?= e($profileErrors['email']) ?></p><?php endif; ?>

            <button type="submit" class="btn">Spremi</button>
        </form>
    </section>

    <section class="card">
        <h2>Promjena lozinke</h2>
        <form method="post" action="<?= e(url('/profil/lozinka')) ?>" novalidate>
            <?= csrf_field() ?>
            <label for="current_password">Trenutna lozinka</label>
            <input type="password" id="current_password" name="current_password" required>
            <?php if (isset($passwordErrors['current'])): ?><p class="field-error"><?= e($passwordErrors['current']) ?></p><?php endif; ?>

            <label for="password">Nova lozinka</label>
            <input type="password" id="password" name="password" required>
            <?php if (isset($passwordErrors['password'])): ?><p class="field-error"><?= e($passwordErrors['password']) ?></p><?php endif; ?>

            <label for="password_confirm">Ponovi novu lozinku</label>
            <input type="password" id="password_confirm" name="password_confirm" required>
            <?php if (isset($passwordErrors['confirm'])): ?><p class="field-error"><?= e($passwordErrors['confirm']) ?></p><?php endif; ?>

            <button type="submit" class="btn">Promijeni lozinku</button>
        </form>
    </section>
</div>

<?php if ($u['role'] === 'user'): ?>
<section class="card">
    <h2>Postani kreator</h2>
    <?php if ($pendingRequest): ?>
        <p class="muted">Vaš zahtjev za ulogu kreatora čeka odluku administratora.</p>
    <?php else: ?>
        <p>Kreatori mogu izrađivati i objavljivati vlastite kvizove. Ulogu odobrava administrator.</p>
        <form method="post" action="<?= e(url('/zahtjev-kreator')) ?>">
            <?= csrf_field() ?>
            <button type="submit" class="btn">Zatraži ulogu kreatora</button>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>

<section class="card">
    <h2>Moji rezultati</h2>
    <div class="stats">
        <div><strong><?= (int) $stats['attempts'] ?></strong><span class="muted">riješenih kvizova</span></div>
        <div><strong><?= e(number_format($stats['avg_accuracy'], 0)) ?> %</strong><span class="muted">prosječna točnost</span></div>
    </div>
    <?php if ($history === []): ?>
        <p class="muted">Još niste riješili nijedan kviz. <a href="<?= e(url('/kvizovi')) ?>">Pregledajte kvizove</a>.</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Kviz</th><th>Bodovi</th><th>Točnost</th><th>Vrijeme</th><th>Datum</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($history as $h): ?>
                    <tr>
                        <td><a href="<?= e(url('/kvizovi/' . $h['quiz_id'])) ?>"><?= e($h['title']) ?></a></td>
                        <td><?= (int) $h['score'] ?>/<?= (int) $h['total'] ?></td>
                        <td><?= e(number_format((float) $h['accuracy'], 0)) ?> %</td>
                        <td><?= $h['time_taken_seconds'] !== null ? e(fmt_duration((int) $h['time_taken_seconds'])) : '-' ?></td>
                        <td><?= e(fmt_date($h['finished_at'], 'd.m.Y. H:i')) ?></td>
                        <td><a href="<?= e(url('/pokusaji/' . $h['id'] . '/rezultat')) ?>">Detalji</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if (\App\Core\Auth::hasRole('creator', 'admin')): ?>
<section class="card" id="api">
    <h2>API tokeni</h2>
    <p class="muted">Token služi za pristup <a href="<?= e(url('/api/v1/kvizovi')) ?>">vlastitom API-ju</a> (stvaranje, izmjena i brisanje vlastitih kvizova).
        Šalje se u zaglavlju <code>Authorization: Bearer &lt;token&gt;</code>.
        Isprobati ga možete u <a href="<?= e(url('/api/docs')) ?>">API dokumentaciji</a> (gumb <em>Authorize</em>).</p>

    <?php if ($newToken): ?>
        <div class="alert alert-warning">
            <p><strong>Vaš novi token</strong> (prikazuje se samo jednom):</p>
            <input type="text" readonly value="<?= e($newToken) ?>" onclick="this.select()" aria-label="Novi API token">
        </div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('/profil/tokeni')) ?>" class="inline-row">
        <?= csrf_field() ?>
        <label for="token_name" class="sr-only">Naziv tokena</label>
        <input type="text" id="token_name" name="token_name" placeholder="npr. Postman" maxlength="100" required style="max-width:260px">
        <button type="submit" class="btn btn-small">Izradi token</button>
    </form>

    <?php if ($tokens !== []): ?>
        <div class="table-wrap" style="margin-top:1rem">
            <table class="table">
                <thead><tr><th>Naziv</th><th>Izrađen</th><th>Zadnje korištenje</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($tokens as $t): ?>
                    <tr>
                        <td><?= e($t['name']) ?></td>
                        <td><?= e(fmt_date($t['created_at'], 'd.m.Y. H:i')) ?></td>
                        <td><?= $t['last_used_at'] ? e(fmt_date($t['last_used_at'], 'd.m.Y. H:i')) : '<span class="muted">nikad</span>' ?></td>
                        <td>
                            <form method="post" action="<?= e(url('/profil/tokeni/' . $t['id'] . '/obrisi')) ?>" class="inline-form" data-confirm="Opozvati ovaj token?">
                                <?= csrf_field() ?>
                                <button type="submit" class="link-button">Opozovi</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php endif; ?>
