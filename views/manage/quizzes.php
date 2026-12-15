<div class="page-head">
    <h1><?= $isAdmin ? 'Svi kvizovi' : 'Moji kvizovi' ?></h1>
    <a class="btn" href="<?= e(url('/upravljanje/kvizovi/novi')) ?>">+ Novi kviz</a>
</div>

<form method="get" action="<?= e(url('/upravljanje/kvizovi')) ?>" class="filter-bar" role="search">
    <div>
        <label for="cms-q">Pretraži kvizove</label>
        <input type="search" id="cms-q" name="q" value="<?= e($search) ?>" maxlength="100"
               placeholder="<?= $isAdmin ? 'naslov, sažetak, ključne riječi, kategorija ili autor' : 'naslov, sažetak, ključne riječi ili kategorija' ?>">
    </div>
    <div>
        <label for="cms-status">Status</label>
        <select id="cms-status" name="status">
            <option value="">Svi statusi</option>
            <?php foreach (\App\Models\Quiz::STATUSES as $s): ?>
                <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(status_label($s)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="btn">Traži</button>
    <?php if ($search !== '' || $status !== null): ?>
        <a href="<?= e(url('/upravljanje/kvizovi')) ?>">Poništi</a>
    <?php endif; ?>
</form>

<?php if ($quizzes === [] && ($search !== '' || $status !== null)): ?>
    <div class="card empty"><p><strong>Nema rezultata.</strong> Nijedan kviz ne odgovara pretrazi. Pokušajte s drugim riječima ili statusom.</p></div>
<?php elseif ($quizzes === []): ?>
    <div class="card empty"><p>Još nema kvizova. Izradite prvi.</p></div>
<?php else: ?>
<p class="muted">Pronađeno kvizova: <?= (int) $pager['total'] ?></p>
<div class="table-wrap">
<table class="table">
    <thead><tr><th>Naslov</th><th>Kategorija</th><?php if ($isAdmin): ?><th>Autor</th><?php endif; ?><th>Status</th><th>Pitanja</th><th>Zadnja izmjena</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($quizzes as $q): ?>
        <tr>
            <td><a href="<?= e(url('/upravljanje/kvizovi/' . $q['id'] . '/uredi')) ?>"><?= e($q['title']) ?></a></td>
            <td><?= e($q['category']) ?></td>
            <?php if ($isAdmin): ?><td><?= e($q['author']) ?></td><?php endif; ?>
            <td><span class="badge badge-<?= e($q['status']) ?>"><?= e(status_label($q['status'])) ?></span>
                <?php if ($q['friends_only']): ?><span class="badge badge-warn">Samo prijatelji</span><?php endif; ?></td>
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
