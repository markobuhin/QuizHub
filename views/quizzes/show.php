<?php if ($preview): ?>
    <div class="alert alert-warning">Pregled: ovaj kviz je <strong><?= e(strtolower(status_label($quiz['status']))) ?></strong> i nije javno vidljiv.
        <a href="<?= e(url('/upravljanje/kvizovi/' . $quiz['id'] . '/uredi')) ?>">Uredi kviz</a></div>
<?php endif; ?>

<article class="card">
    <p class="meta"><span class="badge"><?= e($quiz['category']) ?></span></p>
    <h1><?= e($quiz['title']) ?></h1>
    <div class="meta muted">
        Autor: <?= e($quiz['author']) ?>
        <?php if ($friendship === 'none'): ?>
            <form method="post" action="<?= e(url('/prijatelji')) ?>" class="inline-form">
                <?= csrf_field() ?>
                <input type="hidden" name="username" value="<?= e($quiz['author']) ?>">
                <input type="hidden" name="back" value="/kvizovi/<?= (int) $quiz['id'] ?>">
                <button type="submit" class="link-button">+ Dodaj za prijatelja</button>
            </form>
        <?php elseif (is_array($friendship)): ?>
            <span class="badge"><?= $friendship['status'] === 'accepted' ? 'Prijatelj' : 'Zahtjev na čekanju' ?></span>
        <?php endif; ?>
        <?php if ($quiz['published_at']): ?>&middot; objavljeno <?= e(fmt_date($quiz['published_at'])) ?><?php endif; ?>
        &middot; <?= (int) $quiz['question_count'] ?> pitanja
        <?php if ($ratingSummary['count'] > 0): ?>&middot; <a href="#ocjene"><span aria-hidden="true">★</span> <?= e(number_format((float) $ratingSummary['avg'], 1, ',', '')) ?> (<?= (int) $ratingSummary['count'] ?>)</a><?php endif; ?>
        <?php if ($quiz['time_limit_seconds']): ?>&middot; vrijeme: <?= (int) round($quiz['time_limit_seconds'] / 60) ?> min<?php endif; ?>
        <?php if ($quiz['single_attempt']): ?>&middot; <span class="badge badge-warn">Samo jedan pokušaj</span><?php endif; ?>
        <?php if ($quiz['friends_only']): ?>&middot; <span class="badge badge-warn" title="Kviz vide samo autor, njegovi prijatelji i administrator">Samo prijatelji</span><?php endif; ?>
    </div>

    <?php if (!empty($quiz['image_path'])): ?>
        <img class="quiz-image" src="<?= e(url('/' . $quiz['image_path'])) ?>" alt="">
    <?php endif; ?>

    <p class="lead"><?= e($quiz['summary']) ?></p>

    <?php if (!empty($quiz['content'])): ?>
        <div class="rich-text"><?= $quiz['content'] /* sanitizirano pri spremanju (HtmlSanitizer) */ ?></div>
    <?php endif; ?>

    <?php if (!empty($quiz['keywords'])): ?>
        <p class="meta muted">Ključne riječi: <?= e($quiz['keywords']) ?></p>
    <?php endif; ?>

    <?php if (!empty($quiz['available_until']) && !$unavailable): ?>
        <p class="meta">Kviz se može rješavati do <strong><?= e(fmt_date($quiz['available_until'], 'd.m.Y. H:i')) ?></strong>.</p>
    <?php endif; ?>

    <div class="start-box">
        <?php if ($unavailable): ?>
            <p class="alert alert-warning"><?= e($unavailable) ?></p>
        <?php elseif ($alreadyDone): ?>
            <p class="muted">Ovaj kviz se može riješiti samo jednom, a vi ste ga već riješili.</p>
            <a class="btn btn-secondary" href="<?= e(url('/pokusaji/' . $myBest['id'] . '/rezultat')) ?>">Pogledaj svoj rezultat</a>
        <?php elseif (\App\Core\Auth::check()): ?>
            <form method="post" action="<?= e(url('/kvizovi/' . $quiz['id'] . '/rjesavaj')) ?>" class="inline-form">
                <?= csrf_field() ?>
                <button type="submit" class="btn">Riješi kviz</button>
            </form>
            <?php if ($quiz['time_limit_seconds']): ?>
                <span class="muted">Vrijeme počinje teći kad kliknete.</span>
            <?php endif; ?>
            <?php if ($quiz['single_attempt']): ?>
                <span class="muted">Imate samo jedan pokušaj.</span>
            <?php endif; ?>
        <?php else: ?>
            <a class="btn" href="<?= e(url('/prijava')) ?>">Prijavite se za rješavanje</a>
        <?php endif; ?>
    </div>
</article>

<?php if ($myBest !== null && !$unavailable): ?>
<section class="card challenge-box">
    <h2>Izazovi prijatelja</h2>
    <p>Vaš najbolji rezultat: <strong><?= (int) $myBest['score'] ?>/<?= (int) $myBest['total'] ?></strong>
        <?php if ($myBest['time_taken_seconds'] !== null): ?>za <?= e(fmt_duration((int) $myBest['time_taken_seconds'])) ?><?php endif; ?>.
        Može li netko od prijatelja bolje?</p>
    <?php if ($challengeFriends === []): ?>
        <p class="muted">Još nemate prijatelja. <a href="<?= e(url('/prijatelji')) ?>">Dodajte ih ovdje.</a></p>
    <?php else: ?>
        <form method="post" action="<?= e(url('/kvizovi/' . $quiz['id'] . '/izazovi')) ?>" class="inline-row">
            <?= csrf_field() ?>
            <label for="friend_id" class="sr-only">Prijatelj</label>
            <select id="friend_id" name="friend_id" required>
                <?php foreach ($challengeFriends as $f): ?>
                    <option value="<?= (int) $f['user_id'] ?>"><?= e($f['username']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-small">Pošalji izazov</button>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if (!$preview): \App\Core\View::partial('leaderboard', ['leaderboard' => $leaderboard]); endif; ?>

<?php if (!$preview): \App\Core\View::partial('ratings', [
    'quiz' => $quiz, 'ratingSummary' => $ratingSummary, 'ratings' => $ratings, 'myRating' => $myRating, 'canRate' => $canRate,
]); endif; ?>
<p><a href="<?= e(url('/kvizovi')) ?>">&larr; Natrag na popis</a></p>
