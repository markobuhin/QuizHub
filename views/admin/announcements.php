<div class="page-head">
    <h1>Obavijesti</h1>
    <a class="btn" href="<?= e(url('/admin/obavijesti/nova')) ?>">+ Nova obavijest</a>
</div>
<?php if ($items === []): ?>
    <div class="card empty"><p>Još nema obavijesti.</p></div>
<?php else: ?>
<div class="table-wrap">
<table class="table">
    <thead><tr><th>Naslov</th><th>Kategorija</th><th>Status</th><th>Autor</th><th>Izrađeno</th><th>Zadnja izmjena</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $a): $pub = $a['status'] === 'published'; ?>
        <tr>
            <td><a href="<?= e(url('/admin/obavijesti/' . $a['id'] . '/uredi')) ?>"><?= e($a['title']) ?></a></td>
            <td><?= e($a['category'] ?? 'Općenito') ?></td>
            <td><span class="badge badge-<?= e($a['status']) ?>"><?= $pub ? 'Objavljeno' : 'Nacrt' ?></span></td>
            <td><?= e($a['author']) ?></td>
            <td><?= e(fmt_date($a['created_at'], 'd.m.Y. H:i')) ?></td>
            <td><?= e(fmt_date($a['updated_at'], 'd.m.Y. H:i')) ?></td>
            <td class="inline-row">
                <a href="<?= e(url('/obavijesti/' . $a['id'])) ?>">Pregled</a>
                <form method="post" action="<?= e(url('/admin/obavijesti/' . $a['id'] . ($pub ? '/povuci' : '/objavi'))) ?>" class="inline-form">
                    <?= csrf_field() ?><button type="submit" class="link-button"><?= $pub ? 'Povuci' : 'Objavi' ?></button>
                </form>
                <form method="post" action="<?= e(url('/admin/obavijesti/' . $a['id'] . '/obrisi')) ?>" class="inline-form"
                      data-confirm="Trajno obrisati obavijest &quot;<?= e($a['title']) ?>&quot;?">
                    <?= csrf_field() ?><button type="submit" class="link-button danger">Obriši</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php \App\Core\View::partial('pagination', ['pager' => $pager]); ?>
<?php endif; ?>
