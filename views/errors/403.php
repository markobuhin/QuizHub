<?php
// $roles je postavljen kad stranica traži određenu ulogu (Auth::requireRole); inače je riječ o tuđem sadržaju.
$roles = $roles ?? [];
$who = match (true) {
    $roles === ['admin']                => 'samo administratorima',
    in_array('creator', $roles, true)   => 'samo kreatorima i administratorima',
    default                             => null,
};
?>
<section class="card narrow">
    <h1>403: pristup zabranjen</h1>
    <?php if ($who !== null): ?>
        <p>Stranica <code><?= e(current_path()) ?></code> dostupna je <?= e($who) ?>. Vaš račun nema tu ulogu.</p>
    <?php else: ?>
        <p>Nemate ovlasti za pristup ovoj stranici (<code><?= e(current_path()) ?></code>): sadržaj pripada drugom korisniku.</p>
    <?php endif; ?>
    <p><a class="btn" href="<?= e(url('/')) ?>">Na početnu</a></p>
</section>
