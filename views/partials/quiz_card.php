<?php /** @var array $quiz */ ?>
<article class="card quiz-card<?= !empty($featured) ? ' quiz-card-featured' : '' ?>" style="--hue: <?= category_hue($quiz['category_id'] ?? $quiz['category'] ?? '') ?>">
    <?php if (!empty($quiz['image_path'])): ?>
        <img class="quiz-thumb" src="<?= e(url('/' . $quiz['image_path'])) ?>" alt="" loading="lazy">
    <?php else: ?>
        <div class="quiz-cover" aria-hidden="true"></div>
    <?php endif; ?>
    <div class="quiz-card-body">
        <p class="meta">
            <span class="badge"><?= e($quiz['category']) ?></span>
            <?php if (!empty($badge)): ?><span class="badge badge-accent"><?= e($badge) ?></span><?php endif; ?>
            <?php if (!empty($quiz['friends_only'])): ?><span class="badge badge-warn">Samo prijatelji</span><?php endif; ?>
        </p>
        <h3><a href="<?= e(url('/kvizovi/' . $quiz['id'])) ?>"><?= e($quiz['title']) ?></a></h3>
        <p><?= e($quiz['summary']) ?></p>
        <p class="meta rating-line">
            <?php if ((int) $quiz['rating_count'] > 0): ?>
                <span class="stars" aria-hidden="true">★</span>
                <strong><?= e(number_format((float) $quiz['avg_rating'], 1, ',', '')) ?></strong>
                <span class="muted">(<?= (int) $quiz['rating_count'] ?>)</span>
                <span class="sr-only">prosječna ocjena <?= e((string) $quiz['avg_rating']) ?> od 5</span>
            <?php else: ?>
                <span class="muted">Još nije ocijenjen</span>
            <?php endif; ?>
            <span class="muted">&middot; riješeno <?= (int) $quiz['attempt_count'] ?>×</span>
        </p>
        <p class="meta muted">
            <?= (int) $quiz['question_count'] ?> pitanja &middot; autor: <?= e($quiz['author']) ?>
            <?php if ($quiz['published_at']): ?>&middot; <?= e(fmt_date($quiz['published_at'])) ?><?php endif; ?>
        </p>
    </div>
</article>
