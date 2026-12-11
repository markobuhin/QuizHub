<h1>Zahtjevi za ulogu kreatora</h1>
<?php if ($requests === []): ?>
    <div class="card empty"><p>Nema zahtjeva na čekanju.</p></div>
<?php else: ?>
<div class="table-wrap">
<table class="table">
    <thead><tr><th>Korisnik</th><th>E-mail</th><th>Zatraženo</th><th>Odluka</th></tr></thead>
    <tbody>
    <?php foreach ($requests as $r): ?>
        <tr>
            <td><?= e($r['username']) ?></td>
            <td><?= e($r['email']) ?></td>
            <td><?= e(fmt_date($r['created_at'], 'd.m.Y. H:i')) ?></td>
            <td>
                <form method="post" action="<?= e(url('/admin/zahtjevi/' . $r['id'])) ?>" class="inline-row">
                    <?= csrf_field() ?>
                    <button type="submit" name="decision" value="approve" class="btn btn-small">Odobri</button>
                    <button type="submit" name="decision" value="reject" class="btn btn-small btn-danger">Odbij</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
