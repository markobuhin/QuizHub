<h1>Kategorije</h1>

<section class="card">
    <h2>Nova kategorija</h2>
    <form method="post" action="<?= e(url('/admin/kategorije')) ?>" novalidate>
        <?= csrf_field() ?>
        <label for="name">Naziv</label>
        <input type="text" id="name" name="name" required maxlength="80">
        <label for="description">Opis (neobavezno)</label>
        <input type="text" id="description" name="description" maxlength="255">
        <button type="submit" class="btn">Dodaj</button>
    </form>
</section>

<h2>Postojeće kategorije</h2>
<div class="table-wrap">
<table class="table">
    <thead><tr><th>Naziv i opis</th><th>Kvizova</th><th>Radnje</th></tr></thead>
    <tbody>
    <?php foreach ($categories as $c): ?>
        <tr>
            <td>
                <form method="post" action="<?= e(url('/admin/kategorije/' . $c['id'])) ?>" class="stack-form">
                    <?= csrf_field() ?>
                    <input type="text" name="name" value="<?= e($c['name']) ?>" aria-label="Naziv" required maxlength="80">
                    <input type="text" name="description" value="<?= e((string) $c['description']) ?>" aria-label="Opis" maxlength="255">
                    <button type="submit" class="btn btn-small">Spremi</button>
                </form>
            </td>
            <td><?= (int) $c['quiz_count'] ?></td>
            <td>
                <form method="post" action="<?= e(url('/admin/kategorije/' . $c['id'] . '/obrisi')) ?>" class="inline-form"
                      data-confirm="Obrisati kategoriju &quot;<?= e($c['name']) ?>&quot;?">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-small btn-danger">Obriši</button>
                </form>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<p class="hint">Kategorija koja sadrži kvizove ne može se obrisati.</p>
