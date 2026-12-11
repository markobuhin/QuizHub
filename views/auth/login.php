<section class="card narrow">
    <h1>Prijava</h1>
    <?php if (isset($errors['form'])): ?>
        <div class="alert alert-error" role="alert"><?= e($errors['form']) ?></div>
    <?php endif; ?>
    <form method="post" action="<?= e(url('/prijava')) ?>" novalidate>
        <?= csrf_field() ?>
        <label for="email">E-mail</label>
        <input type="email" id="email" name="email" value="<?= e($old['email'] ?? '') ?>" required autofocus>

        <label for="password">Lozinka</label>
        <input type="password" id="password" name="password" required>

        <button type="submit" class="btn">Prijavi se</button>
    </form>
    <p class="muted">Nemaš račun? <a href="<?= e(url('/registracija')) ?>">Registriraj se</a></p>
</section>
