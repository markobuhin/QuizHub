<?php
/**
 * @var array $days [['day' => 'Y-m-d', 'manual' => ?array, 'shown' => ?array], ...]
 * @var array $proposals @var array $recent @var array $quizzes @var string $today @var string $last
 */
$weekday = ['Ned', 'Pon', 'Uto', 'Sri', 'Čet', 'Pet', 'Sub'];
$dayLabel = static fn (string $d): string => $weekday[(int) date('w', strtotime($d))] . ' ' . date('d.m.', strtotime($d));
?>
<h1>Kviz dana</h1>
<p class="muted">Ovdje određujete kviz dana. Dani za koje ništa ne postavite dobivaju automatski izabran objavljeni kviz.
    Kreatori mogu predložiti svoje kvizove, a vi ih odobrite za određeni datum ili odbijete.</p>

<section class="card">
    <h2>Prijedlozi kreatora <?php if ($proposals !== []): ?><span class="count-badge"><?= count($proposals) ?></span><?php endif; ?></h2>
    <?php if ($proposals === []): ?>
        <p class="muted">Nema prijedloga koji čekaju odluku.</p>
    <?php else: ?>
        <ul class="plain-list">
            <?php foreach ($proposals as $p): ?>
                <li class="proposal">
                    <p class="meta">
                        <a href="<?= e(url('/kvizovi/' . $p['quiz_id'])) ?>"><strong><?= e($p['quiz_title']) ?></strong></a>
                        <span class="muted">&middot; predlaže <?= e($p['username']) ?>, <?= e(fmt_date($p['created_at'], 'd.m.Y.')) ?>
                            &middot; riješeno <?= (int) $p['attempts'] ?>×<?= $p['avg_rating'] !== null ? ' &middot; ★ ' . e(number_format((float) $p['avg_rating'], 1, ',', '')) : '' ?></span>
                        <?php if ($p['quiz_status'] !== 'published'): ?><span class="badge badge-off">kviz više nije objavljen</span><?php endif; ?>
                    </p>
                    <?php if ($p['note'] !== null): ?><p class="proposal-note">„<?= e($p['note']) ?>”</p><?php endif; ?>
                    <div class="inline-row">
                        <form method="post" action="<?= e(url('/admin/kviz-dana')) ?>" class="inline-row">
                            <?= csrf_field() ?>
                            <input type="hidden" name="proposal_id" value="<?= (int) $p['id'] ?>">
                            <label for="pday<?= (int) $p['id'] ?>" class="sr-only">Datum</label>
                            <input type="date" id="pday<?= (int) $p['id'] ?>" name="day" value="<?= e(date('Y-m-d', strtotime('+1 day'))) ?>"
                                   min="<?= e($today) ?>" required>
                            <button type="submit" class="btn btn-small" <?= $p['quiz_status'] !== 'published' ? 'disabled' : '' ?>>Odobri za taj datum</button>
                        </form>
                        <form method="post" action="<?= e(url('/admin/kviz-dana/prijedlozi/' . $p['id'] . '/odbij')) ?>" class="inline-form">
                            <?= csrf_field() ?><button type="submit" class="link-button danger">Odbij</button>
                        </form>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="card">
    <h2>Raspored za sljedećih 14 dana</h2>
    <div class="table-wrap">
        <table class="table daily-table">
            <thead><tr><th>Dan</th><th>Kviz dana</th><th>Promijeni</th></tr></thead>
            <tbody>
            <?php foreach ($days as $d):
                $manual = $d['manual'];
                $shown = $d['shown'];
                $manualActive = $manual !== null && $shown !== null && empty($shown['daily_auto']);
            ?>
                <tr<?= $d['day'] === $today ? ' class="today"' : '' ?>>
                    <td><strong><?= e($dayLabel($d['day'])) ?></strong><?= $d['day'] === $today ? ' <span class="badge">danas</span>' : '' ?></td>
                    <td>
                        <?php if ($shown !== null): ?>
                            <a href="<?= e(url('/kvizovi/' . $shown['id'])) ?>"><?= e($shown['title']) ?></a>
                        <?php else: ?>
                            <span class="muted">nema objavljenih kvizova</span>
                        <?php endif; ?>
                        <br>
                        <?php if ($manualActive): ?>
                            <span class="badge badge-ok">postavio admin</span>
                        <?php else: ?>
                            <span class="badge">automatski</span>
                            <?php if ($manual !== null): ?><span class="muted"> (postavljeni kviz „<?= e($manual['title']) ?>” više nije dostupan)</span><?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td>
                        <form method="post" action="<?= e(url('/admin/kviz-dana')) ?>" class="inline-row">
                            <?= csrf_field() ?>
                            <input type="hidden" name="day" value="<?= e($d['day']) ?>">
                            <label for="q<?= e($d['day']) ?>" class="sr-only">Kviz za <?= e($dayLabel($d['day'])) ?></label>
                            <select id="q<?= e($d['day']) ?>" name="quiz_id" required>
                                <option value="">Odaberi kviz…</option>
                                <?php foreach ($quizzes as $q): ?>
                                    <option value="<?= (int) $q['id'] ?>" <?= $manual && (int) $manual['quiz_id'] === (int) $q['id'] ? 'selected' : '' ?>><?= e($q['title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-small">Postavi</button>
                        </form>
                        <?php if ($manual !== null): ?>
                            <form method="post" action="<?= e(url('/admin/kviz-dana/ukloni')) ?>" class="inline-form">
                                <?= csrf_field() ?><input type="hidden" name="day" value="<?= e($d['day']) ?>">
                                <button type="submit" class="link-button">Vrati na automatski</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <form method="post" action="<?= e(url('/admin/kviz-dana')) ?>" class="filter-bar">
        <?= csrf_field() ?>
        <div>
            <label for="far-day">Kasniji datum</label>
            <input type="date" id="far-day" name="day" min="<?= e($today) ?>" value="<?= e(date('Y-m-d', strtotime($last . ' +1 day'))) ?>" required>
        </div>
        <div>
            <label for="far-quiz">Kviz</label>
            <select id="far-quiz" name="quiz_id" required>
                <option value="">Odaberi kviz…</option>
                <?php foreach ($quizzes as $q): ?><option value="<?= (int) $q['id'] ?>"><?= e($q['title']) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="filter-actions"><button type="submit" class="btn">Postavi</button></div>
    </form>
</section>

<?php if ($recent !== []): ?>
<section class="card">
    <h2>Zadnje odluke o prijedlozima</h2>
    <ul class="plain-list">
        <?php foreach ($recent as $r): ?>
            <li>
                <span class="badge <?= $r['status'] === 'accepted' ? 'badge-ok' : 'badge-off' ?>"><?= $r['status'] === 'accepted' ? 'Odobreno' : 'Odbijeno' ?></span>
                <?= e($r['quiz_title']) ?> <span class="muted">&middot; <?= e($r['username']) ?>
                <?= $r['day'] ? '&middot; kviz dana ' . e(fmt_date($r['day'], 'd.m.Y.')) : '' ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php endif; ?>
