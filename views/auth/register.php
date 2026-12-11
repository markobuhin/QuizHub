<section class="card narrow">
    <h1>Registracija</h1>
    <form method="post" action="<?= e(url('/registracija')) ?>" novalidate>
        <?= csrf_field() ?>
        <label for="username">Korisničko ime</label>
        <input type="text" id="username" name="username" value="<?= e($old['username'] ?? '') ?>" required autofocus>
        <?php if (isset($errors['username'])): ?><p class="field-error"><?= e($errors['username']) ?></p><?php endif; ?>

        <label for="email">E-mail</label>
        <input type="email" id="email" name="email" value="<?= e($old['email'] ?? '') ?>" required>
        <?php if (isset($errors['email'])): ?><p class="field-error"><?= e($errors['email']) ?></p><?php endif; ?>

        <label for="password">Lozinka</label>
        <input type="password" id="password" name="password" required>
        <p class="hint">Najmanje 8 znakova, barem jedno slovo i jedna znamenka.</p>
        <?php if (isset($errors['password'])): ?><p class="field-error"><?= e($errors['password']) ?></p><?php endif; ?>

        <label for="password_confirm">Ponovi lozinku</label>
        <input type="password" id="password_confirm" name="password_confirm" required>
        <?php if (isset($errors['password_confirm'])): ?><p class="field-error"><?= e($errors['password_confirm']) ?></p><?php endif; ?>

        <button type="submit" class="btn">Stvori račun</button>
    </form>
    <p class="muted">Već imaš račun? <a href="<?= e(url('/prijava')) ?>">Prijavi se</a></p>
</section>
