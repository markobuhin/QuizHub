<div class="page-head">
    <h1><?= $isAdmin ? 'Svi kvizovi' : 'Moji kvizovi' ?></h1>
    <a class="btn" href="<?= e(url('/upravljanje/kvizovi/novi')) ?>">+ Novi kviz</a>
</div>

<?php if ($quizzes === []): ?>
    <div class="card empty"><p>Još nema kvizova. Izradite prvi.</p></div>
<?php else: ?>
<div class="table-wrap">
<table class="table">
    <thead><tr><th>Naslov</th><th>Kategorija</th><?php if ($isAdmin): ?><th>Autor</th><?php endif; ?><th>Status</th><th>Pitanja</th><th>Zadnja izmjena</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($quizzes as $q): ?>
        <tr>
            <td><a href="<?= e(url('/upravljanje/kvizovi/' . $q['id'] . '/uredi')) ?>"><?= e($q['title']) ?></a></td>
            <td><?= e($q['category']) ?></td>
            <?php if ($isAdmin): ?><td><?= e($q['author']) ?></td><?php endif; ?>
            <td><span class="badge badge-<?= e($q['status']) ?>"><?= e(status_label($q['status'])) ?></span></td>
            <td><?= (int) $q['approved_questions'] ?>/<?= (int) $q['total_questions'] ?> odobreno</td>
            <td><?= e(fmt_date($q['updated_at'], 'd.m.Y. H:i')) ?></td>
            <td><a href="<?= e(url('/upravljanje/kvizovi/' . $q['id'] . '/uredi')) ?>">Uredi</a></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php \App\Core\View::partial('pagination', ['pager' => $pager]); ?>
<?php endif; ?>
