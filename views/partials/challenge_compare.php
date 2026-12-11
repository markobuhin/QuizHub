<?php
/** Usporedba rezultata u izazovu. @var array $c (Challenge::find / forUser) */
$w = $c['status'] === 'completed' ? \App\Models\Challenge::winner($c) : null;
$row = static function (string $name, $score, $total, $acc, $time, bool $won): string {
    return '<tr' . ($won ? ' class="winner"' : '') . '><td>' . e($name) . ($won ? ' <span class="badge badge-ok">pobjednik</span>' : '') . '</td>'
        . '<td>' . ($score === null ? '–' : (int) $score . '/' . (int) $total) . '</td>'
        . '<td>' . ($acc === null ? '–' : e(number_format((float) $acc, 0)) . ' %') . '</td>'
        . '<td>' . ($time === null ? '–' : e(fmt_duration((int) $time))) . '</td></tr>';
};
?>
<div class="table-wrap">
    <table class="table compare-table">
        <thead><tr><th>Igrač</th><th>Bodovi</th><th>Točnost</th><th>Vrijeme</th></tr></thead>
        <tbody>
            <?= $row($c['challenger'], $c['c1_score'], $c['c1_total'], $c['c1_accuracy'], $c['c1_time'], $w === 'challenger') ?>
            <?= $row($c['challenged'], $c['c2_score'], $c['c2_total'], $c['c2_accuracy'], $c['c2_time'], $w === 'challenged') ?>
        </tbody>
    </table>
</div>
