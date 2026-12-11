<?php
/**
 * @var array $quiz
 * @var array $ratingSummary  ['avg' => float|null, 'count' => int]
 * @var array $ratings
 * @var array|null $myRating
 * @var bool $canRate
 */
use App\Core\Auth;

$stars = static fn (int $n): string => str_repeat('★', $n) . str_repeat('☆', 5 - $n);
?>
<section class="card" id="ocjene">
    <h2>Ocjene i komentari</h2>
    <?php if ($ratingSummary['count'] > 0): ?>
        <p class="rating-summary">
            <span class="stars" aria-hidden="true"><?= $stars((int) round($ratingSummary['avg'])) ?></span>
            <strong><?= e(number_format((float) $ratingSummary['avg'], 1, ',', '')) ?></strong> / 5
            <span class="muted">(ocjena: <?= (int) $ratingSummary['count'] ?>)</span>
        </p>
    <?php else: ?>
        <p class="muted">Kviz još nije ocijenjen.</p>
    <?php endif; ?>

    <?php if ($canRate): ?>
        <form method="post" action="<?= e(url('/kvizovi/' . $quiz['id'] . '/ocjena')) ?>" class="rating-form">
            <?= csrf_field() ?>
            <fieldset class="star-input">
                <legend><?= $myRating ? 'Vaša ocjena (možete je promijeniti)' : 'Ocijenite kviz' ?></legend>
                <div class="star-row">
                <?php for ($i = 5; $i >= 1; $i--): ?>
                    <input type="radio" id="star<?= $i ?>" name="rating" value="<?= $i ?>" required
                        <?= $myRating && (int) $myRating['rating'] === $i ? 'checked' : '' ?>>
                    <label for="star<?= $i ?>" title="<?= $i ?> od 5">★<span class="sr-only"><?= $i ?> od 5</span></label>
                <?php endfor; ?>
                </div>
            </fieldset>
            <label for="comment">Komentar (neobavezno)</label>
            <textarea id="comment" name="comment" rows="3" maxlength="<?= \App\Controllers\RatingController::COMMENT_MAX ?>"><?= e($myRating['comment'] ?? '') ?></textarea>
            <button type="submit" class="btn"><?= $myRating ? 'Spremi izmjenu' : 'Pošalji ocjenu' ?></button>
        </form>
    <?php elseif (Auth::check()): ?>
        <p class="muted">Kviz možete ocijeniti nakon što ga riješite.</p>
    <?php else: ?>
        <p class="muted"><a href="<?= e(url('/prijava')) ?>">Prijavite se</a> i riješite kviz da biste ga ocijenili.</p>
    <?php endif; ?>

    <?php if ($ratings !== []): ?>
        <ul class="plain-list comment-list">
            <?php foreach ($ratings as $r): ?>
                <li>
                    <div class="meta inline-row">
                        <strong><?= e($r['username']) ?></strong>
                        <span class="stars" aria-hidden="true"><?= $stars((int) $r['rating']) ?></span>
                        <span class="sr-only">ocjena <?= (int) $r['rating'] ?> od 5</span>
                        <span class="muted">&middot; <?= e(fmt_date($r['updated_at'], 'd.m.Y.')) ?></span>
                        <?php if ((int) $r['user_id'] === Auth::id() || Auth::hasRole('admin')): ?>
                            <form method="post" action="<?= e(url('/ocjene/' . $r['id'] . '/obrisi')) ?>" class="inline-form"
                                  data-confirm="Obrisati ovu ocjenu?">
                                <?= csrf_field() ?><button type="submit" class="link-button danger">Obriši</button>
                            </form>
                        <?php endif; ?>
                    </div>
                    <?php if ($r['comment'] !== null): ?>
                        <p class="comment-text"><?= nl2br(e($r['comment'])) ?></p>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
