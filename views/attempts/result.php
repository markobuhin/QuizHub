<?php /** @var array $attempt @var array $questions @var array $answers @var array $leaderboard */ ?>
<h1>Rezultat: <?= e($attempt['quiz_title']) ?></h1>

<section class="card result-summary">
    <p class="score"><?= (int) $attempt['score'] ?> / <?= (int) $attempt['total'] ?></p>
    <p>Točnost: <strong><?= e(number_format((float) $attempt['accuracy'], 0)) ?> %</strong>
        <?php if ($attempt['time_taken_seconds'] !== null): ?>
            &middot; vrijeme: <strong><?= e(fmt_duration((int) $attempt['time_taken_seconds'])) ?></strong>
        <?php endif; ?>
    </p>
    <p>
        <a class="btn btn-small" href="<?= e(url('/kvizovi/' . $attempt['quiz_id'])) ?>">Natrag na kviz</a>
        <a class="btn btn-small btn-secondary" href="<?= e(url('/profil')) ?>">Moji rezultati</a>
    </p>
</section>

<?php foreach ($challenges as $c): $w = \App\Models\Challenge::winner($c); ?>
    <section class="card challenge-result">
        <h2>Izazov: <?= e($c['challenger']) ?> protiv vas</h2>
        <?php \App\Core\View::partial('challenge_compare', ['c' => $c]); ?>
        <p class="challenge-outcome"><?= $w === 'challenged' ? 'Pobijedili ste! 🎉' : ($w === 'draw' ? 'Neriješeno!' : e($c['challenger']) . ' je ovaj put bolji. Pokušajte ponovno!') ?></p>
    </section>
<?php endforeach; ?>

<section class="card">
    <h2>Pregled odgovora</h2>
    <?php if ($questions === []): ?>
        <p class="muted">Za ovaj pokušaj nisu spremljeni pojedinačni odgovori (npr. pokušaj iz testnih podataka).</p>
    <?php endif; ?>
    <?php foreach ($questions as $i => $q):
        $row = $answers[(int) $q['id']];
        $given = $row['given'] ?? null;
        $givenIds = $given['ids'] ?? [];
        $ok = (int) $row['is_correct'] === 1;
    ?>
        <div class="question-item">
            <p><strong><?= $i + 1 ?>. <?= e($q['question_text']) ?></strong>
                <span class="badge <?= $ok ? 'badge-ok' : 'badge-off' ?>"><?= $ok ? 'Točno' : 'Netočno' ?></span></p>

            <?php if ($q['type'] === 'fill_in'): ?>
                <p>Vaš odgovor: <?= $given ? '<em>' . e($given['text']) . '</em>' : '<span class="muted">nije odgovoreno</span>' ?></p>
                <p class="muted">Prihvaćeni odgovori:
                    <?= e(implode(', ', array_map(static fn ($a) => $a['answer_text'], array_filter($q['answers'], static fn ($a) => (int) $a['is_correct'])))) ?></p>
            <?php else: ?>
                <ul class="answer-list">
                    <?php foreach ($q['answers'] as $a):
                        $chosen = in_array((int) $a['id'], $givenIds, true);
                        $correct = (int) $a['is_correct'] === 1;
                    ?>
                        <li class="<?= $correct ? 'correct' : ($chosen ? 'wrong' : '') ?>">
                            <?= e($a['answer_text']) ?>
                            <?php if ($chosen): ?><span class="muted">(vaš odabir)</span><?php endif; ?>
                            <?php if ($correct): ?><span aria-label="točan odgovor">&#10003;</span><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if ($givenIds === []): ?><p class="muted">Nije odgovoreno.</p><?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</section>

<?php \App\Core\View::partial('leaderboard', ['leaderboard' => $leaderboard]); ?>
