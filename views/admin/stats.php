<?php
/**
 * @var array $totals @var array $perDay @var array $byCategory @var array $byRole @var array $ratings @var array $top
 */
use App\Core\View;

$num = static fn ($v, int $dec = 1): string => $v === null ? '–' : number_format((float) $v, $dec, ',', '.');
$dayMax = max(1, ...array_column($perDay, 'value'));
$dayTotal = array_sum(array_column($perDay, 'value'));
?>
<h1>Statistika</h1>

<div class="stat-tiles">
    <div class="stat-tile"><span class="stat-label">Aktivni korisnici</span><span class="stat-value"><?= (int) $totals['users'] ?></span></div>
    <div class="stat-tile"><span class="stat-label">Objavljeni kvizovi</span><span class="stat-value"><?= (int) $totals['quizzes'] ?></span></div>
    <div class="stat-tile"><span class="stat-label">Riješeni kvizovi</span><span class="stat-value"><?= (int) $totals['attempts'] ?></span></div>
    <div class="stat-tile"><span class="stat-label">Prosječna točnost</span><span class="stat-value"><?= $num($totals['avg_accuracy']) ?><small> %</small></span></div>
    <div class="stat-tile"><span class="stat-label">Prosječna ocjena</span><span class="stat-value"><?= $num($totals['avg_rating']) ?><small> / 5</small></span>
        <span class="stat-sub">iz <?= (int) $totals['ratings'] ?> ocjena</span></div>
    <div class="stat-tile"><span class="stat-label">Izazovi</span><span class="stat-value"><?= (int) $totals['challenges'] ?></span></div>
</div>

<section class="card">
    <h2>Rješavanja po danima</h2>
    <p class="muted">Zadnjih 14 dana &middot; ukupno <?= $dayTotal ?></p>
    <figure class="chart">
        <figcaption class="sr-only">Broj riješenih kvizova po danu, zadnjih 14 dana</figcaption>
        <div class="col-chart">
            <div class="col-axis" aria-hidden="true"><span><?= $dayMax ?></span><span>0</span></div>
            <div class="col-plot" role="list">
                <?php foreach ($perDay as $i => $d):
                    $label = date('j.n.', strtotime($d['date']));
                    $tip = date('d.m.Y.', strtotime($d['date'])) . ': ' . $d['value'] . ' rješavanja';
                ?>
                    <div class="col" role="listitem">
                        <span class="col-bar chart-mark<?= $d['value'] === 0 ? ' is-zero' : '' ?>" tabindex="0"
                              style="height: <?= number_format($d['value'] / $dayMax * 100, 2, '.', '') ?>%"
                              data-tip="<?= e($tip) ?>" aria-label="<?= e($tip) ?>"></span>
                        <span class="col-label" aria-hidden="true"><?= $i % 2 === 1 || $i === count($perDay) - 1 ? e($label) : '' ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <details class="chart-table">
            <summary>Prikaži kao tablicu</summary>
            <table class="table">
                <thead><tr><th>Datum</th><th>Rješavanja</th></tr></thead>
                <tbody>
                <?php foreach (array_reverse($perDay) as $d): ?>
                    <tr><td><?= e(date('d.m.Y.', strtotime($d['date']))) ?></td><td><?= (int) $d['value'] ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </details>
    </figure>
</section>

<div class="grid-2 stats-grid">
    <section class="card">
        <h2>Prosječna točnost po kategoriji</h2>
        <?php if ($byCategory === []): ?>
            <p class="muted">Još nema riješenih kvizova.</p>
        <?php else: ?>
            <?php View::partial('hbar_chart', [
                'caption' => 'Prosječna točnost po kategoriji, u postocima',
                'unit'    => ' %',
                'max'     => 100,
                'rows'    => array_map(static fn ($r) => $r + ['tip' => "{$r['label']}: " . number_format($r['value'], 1, ',', '') . " % ({$r['n']} rješavanja)"], $byCategory),
            ]); ?>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Korisnici po ulogama</h2>
        <?php View::partial('hbar_chart', ['caption' => 'Broj aktivnih korisnika po ulozi', 'rows' => $byRole]); ?>
    </section>

    <section class="card">
        <h2>Raspodjela ocjena</h2>
        <?php if ((int) $totals['ratings'] === 0): ?>
            <p class="muted">Još nema ocjena.</p>
        <?php else: ?>
            <?php View::partial('hbar_chart', ['caption' => 'Broj ocjena po vrijednosti', 'rows' => $ratings]); ?>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Najrješavaniji kvizovi</h2>
        <?php if ($top === []): ?>
            <p class="muted">Još nema riješenih kvizova.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Kviz</th><th class="num">Rješavanja</th><th class="num">Točnost</th><th class="num">Ocjena</th></tr></thead>
                    <tbody>
                    <?php foreach ($top as $q): ?>
                        <tr>
                            <td><a href="<?= e(url('/kvizovi/' . $q['id'])) ?>"><?= e($q['title']) ?></a><br><span class="muted"><?= e($q['author']) ?></span></td>
                            <td class="num"><?= (int) $q['attempts'] ?></td>
                            <td class="num"><?= $num($q['acc'], 0) ?> %</td>
                            <td class="num"><?= $q['rating'] !== null ? '★ ' . $num($q['rating']) : '–' ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
