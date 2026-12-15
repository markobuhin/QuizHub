<?php
/**
 * Kviz dana na stranici uređivanja kviza.
 * Kreator može samo predložiti kviz, a datum određuje administrator (stranica Kviz dana).
 * @var array $quiz @var string[] $dailyDays @var array|null $dailyProposal
 */
use App\Core\Auth;

$statusText = ['pending' => 'čeka odluku administratora', 'accepted' => 'odobren', 'rejected' => 'nije odabran'];
?>
<section class="card daily-box">
    <h2>Kviz dana</h2>
    <?php if ($dailyDays !== []): ?>
        <p>Ovaj kviz je kviz dana:
            <strong><?= e(implode(', ', array_map(static fn ($d) => fmt_date($d, 'd.m.Y.'), $dailyDays))) ?></strong></p>
    <?php endif; ?>

    <?php if (!empty($quiz['friends_only'])): ?>
        <p class="muted">Kviz vide samo prijatelji autora, pa ne može biti kviz dana (kviz dana vide svi).
            Za to ga najprije učinite javnim (isključite „Kviz vide samo moji prijatelji”).</p>
    <?php elseif (Auth::hasRole('admin')): ?>
        <p class="muted">Kao administrator kviz dana određujete na stranici
            <a href="<?= e(url('/admin/kviz-dana')) ?>">Kviz dana</a>.</p>
    <?php elseif ($quiz['status'] !== 'published'): ?>
        <p class="muted">Kad objavite kviz, moći ćete ga predložiti administratoru za kviz dana.</p>
    <?php elseif ($dailyProposal !== null && $dailyProposal['status'] === 'pending'): ?>
        <p><span class="badge badge-warn">Prijedlog poslan</span>
            <span class="muted"><?= e(fmt_date($dailyProposal['created_at'], 'd.m.Y.')) ?> &middot; <?= $statusText['pending'] ?></span></p>
    <?php else: ?>
        <?php if ($dailyProposal !== null): ?>
            <p class="muted">Zadnji prijedlog (<?= e(fmt_date($dailyProposal['created_at'], 'd.m.Y.')) ?>):
                <?= e($statusText[$dailyProposal['status']]) ?>.</p>
        <?php endif; ?>
        <p class="muted">Kviz dana bira administrator. Možete mu predložiti ovaj kviz.</p>
        <form method="post" action="<?= e(url('/upravljanje/kvizovi/' . $quiz['id'] . '/predlozi-kviz-dana')) ?>">
            <?= csrf_field() ?>
            <label for="daily-note">Napomena za administratora (neobavezno)</label>
            <input type="text" id="daily-note" name="note" maxlength="<?= \App\Controllers\DailyQuizController::NOTE_MAX ?>"
                   placeholder="npr. dobar za vikend, prigodan za blagdan…">
            <button type="submit" class="btn btn-small">Predloži za kviz dana</button>
        </form>
    <?php endif; ?>
</section>
