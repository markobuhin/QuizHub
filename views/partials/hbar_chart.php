<?php
/**
 * Vodoravni stupčasti graf (jedna serija, jedna boja) s brojem na kraju svakog stupca,
 * oblačićem na prelazak mišem / fokus i tablicom kao alternativnim prikazom.
 * @var array  $rows    [['label' => string, 'value' => int|float, 'sr' => ?string, 'tip' => ?string], ...]
 * @var string $caption naslov grafa (za čitače zaslona i tablicu)
 * @var string $unit    jedinica iza vrijednosti (npr. ' %'), može biti ''
 * @var float|null $max fiksni maksimum osi (npr. 100 za postotke); null = najveća vrijednost
 */
$unit = $unit ?? '';
$max = $max ?? max(1, ...array_map(static fn ($r) => (float) $r['value'], $rows ?: [['value' => 1]]));
$fmt = static fn ($v): string => (fmod((float) $v, 1.0) === 0.0 ? (string) (int) $v : number_format((float) $v, 1, ',', '')) . $unit;
?>
<figure class="chart">
    <figcaption class="sr-only"><?= e($caption) ?></figcaption>
    <div class="hbar-chart" role="list">
        <?php foreach ($rows as $r):
            $pct = $max > 0 ? max(0, min(100, (float) $r['value'] / $max * 100)) : 0;
            $tip = $r['tip'] ?? (($r['sr'] ?? $r['label']) . ': ' . $fmt($r['value']));
        ?>
            <div class="hbar-row" role="listitem">
                <span class="hbar-label"><span aria-hidden="<?= isset($r['sr']) ? 'true' : 'false' ?>"><?= e($r['label']) ?></span><?php if (isset($r['sr'])): ?><span class="sr-only"><?= e($r['sr']) ?></span><?php endif; ?></span>
                <span class="hbar-track">
                    <span class="hbar-bar chart-mark" style="width: <?= number_format($pct, 2, '.', '') ?>%" tabindex="0" data-tip="<?= e($tip) ?>"
                          aria-label="<?= e($tip) ?>"></span>
                </span>
                <span class="hbar-value"><?= e($fmt($r['value'])) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <details class="chart-table">
        <summary>Prikaži kao tablicu</summary>
        <table class="table">
            <caption class="sr-only"><?= e($caption) ?></caption>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr><th scope="row"><?= e($r['sr'] ?? $r['label']) ?></th><td><?= e($fmt($r['value'])) ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </details>
</figure>
