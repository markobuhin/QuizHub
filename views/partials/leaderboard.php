<?php /** @var array $leaderboard */ ?>
<section class="card">
    <h2>Rang lista</h2>
    <?php if ($leaderboard === []): ?>
        <p class="muted">Još nitko nije riješio ovaj kviz. Budite prvi!</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>#</th><th>Korisnik</th><th>Bodovi</th><th>Točnost</th><th>Vrijeme</th></tr></thead>
                <tbody>
                <?php foreach ($leaderboard as $i => $row): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= e($row['username']) ?></td>
                        <td><?= (int) $row['score'] ?>/<?= (int) $row['total'] ?></td>
                        <td><?= e(number_format((float) $row['accuracy'], 0)) ?> %</td>
                        <td><?= $row['time_taken_seconds'] !== null ? e(fmt_duration((int) $row['time_taken_seconds'])) : '-' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
