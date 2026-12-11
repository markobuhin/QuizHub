<?php
use App\Core\Auth;
use App\Core\Flash;

$currentUser = Auth::user();
$pageTitle = isset($title) ? $title . ' | ' . config('app.name') : config('app.name');
// Pojedini prikazi mogu postaviti $pageStyles / $pageScripts (nizovi URL-ova) za dodatne datoteke.
$pageStyles  = $pageStyles ?? [];
$pageScripts = $pageScripts ?? [];
?>
<!DOCTYPE html>
<html lang="hr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <script>
        (function () {
            try {
                var t = localStorage.getItem('theme');
                if (t === 'dark' || t === 'light') { document.documentElement.setAttribute('data-theme', t); }
            } catch (e) { /* localStorage nedostupan: vrijedi postavka sustava */ }
        })();
    </script>
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
    <?php foreach ($pageStyles as $href): ?><link rel="stylesheet" href="<?= e($href) ?>"><?php endforeach; ?>
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= e(url('/')) ?>"><?= e(config('app.name')) ?></a>
        <nav class="nav" aria-label="Glavni izbornik">
            <a href="<?= e(url('/')) ?>"<?= nav_attr('/') ?>>Početna</a>
            <a href="<?= e(url('/kvizovi')) ?>"<?= nav_attr('/kvizovi') ?>>Kvizovi</a>
            <a href="<?= e(url('/obavijesti')) ?>"<?= nav_attr('/obavijesti') ?>>Obavijesti</a>
            <a href="<?= e(url('/o-projektu')) ?>"<?= nav_attr('/o-projektu') ?>>O projektu</a>
            <?php if ($currentUser): ?>
                <?php if (Auth::hasRole('creator', 'admin')): ?>
                    <a href="<?= e(url('/upravljanje/kvizovi')) ?>"<?= nav_attr('/upravljanje') ?>>Moji kvizovi</a>
                <?php endif; ?>
                <?php if (Auth::hasRole('admin')): ?>
                    <details class="nav-menu">
                        <summary>Administracija</summary>
                        <div class="nav-menu-list">
                            <a href="<?= e(url('/admin/statistika')) ?>">Statistika</a>
                            <?php $dailyPending = \App\Models\DailyQuiz::pendingCount(); ?>
                            <a href="<?= e(url('/admin/kviz-dana')) ?>">Kviz dana<?php if ($dailyPending > 0): ?> (<?= $dailyPending ?> <?= $dailyPending === 1 ? 'prijedlog' : 'prijedloga' ?>)<?php endif; ?></a>
                            <a href="<?= e(url('/admin/korisnici')) ?>">Korisnici</a>
                            <a href="<?= e(url('/admin/zahtjevi')) ?>">Zahtjevi za kreatora</a>
                            <a href="<?= e(url('/admin/kategorije')) ?>">Kategorije</a>
                            <a href="<?= e(url('/admin/obavijesti')) ?>">Obavijesti (uređivanje)</a>
                        </div>
                    </details>
                <?php endif; ?>
                <?php
                $unread = \App\Models\Notification::unreadCount((int) $currentUser['id']);
                $openChallenges = \App\Models\Challenge::pendingCount((int) $currentUser['id']);
                ?>
                <a href="<?= e(url('/moje-obavijesti')) ?>" class="nav-bell" title="Moje obavijesti">
                    <span aria-hidden="true">🔔</span><span class="sr-only">Moje obavijesti</span><?php if ($unread > 0): ?><span class="count-badge"><?= $unread ?><span class="sr-only"> nepročitanih</span></span><?php endif; ?></a>
                <details class="nav-menu nav-user">
                    <summary><?= e($currentUser['username']) ?><?php if ($openChallenges > 0): ?><span class="count-badge"><?= $openChallenges ?><span class="sr-only"> izazova čeka</span></span><?php endif; ?></summary>
                    <div class="nav-menu-list">
                        <a href="<?= e(url('/profil')) ?>">Profil i rezultati</a>
                        <a href="<?= e(url('/prijatelji')) ?>">Prijatelji</a>
                        <a href="<?= e(url('/izazovi')) ?>">Izazovi<?php if ($openChallenges > 0): ?> (<?= $openChallenges ?>)<?php endif; ?></a>
                        <a href="<?= e(url('/moje-obavijesti')) ?>">Moje obavijesti<?php if ($unread > 0): ?> (<?= $unread ?>)<?php endif; ?></a>
                        <form method="post" action="<?= e(url('/odjava')) ?>">
                            <?= csrf_field() ?>
                            <button type="submit" class="link-button">Odjava</button>
                        </form>
                    </div>
                </details>
            <?php else: ?>
                <a href="<?= e(url('/prijava')) ?>"<?= nav_attr('/prijava') ?>>Prijava</a>
                <a class="btn btn-small" href="<?= e(url('/registracija')) ?>">Registracija</a>
            <?php endif; ?>
            <button type="button" class="theme-toggle" id="theme-toggle" aria-pressed="false" title="Promijeni temu">
                <span class="theme-icon" aria-hidden="true">🌙</span><span class="sr-only">Tamni način rada</span>
            </button>
        </nav>
    </div>
</header>

<main class="container">
    <?php foreach (Flash::pull() as $flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>" role="alert"><?= e($flash['message']) ?></div>
    <?php endforeach; ?>

    <?= $content ?>
</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <span class="brand brand-small"><?= e(config('app.name')) ?></span>
        <span>&copy; <?= date('Y') ?> &middot; projekt iz kolegija Napredne PHP tehnologije</span>
        <span class="footer-links">
            <a href="<?= e(url('/kvizovi')) ?>">Kvizovi</a>
            <a href="<?= e(url('/obavijesti')) ?>">Obavijesti</a>
            <a href="<?= e(url('/o-projektu')) ?>">O projektu</a>
            <a href="<?= e(url('/api/docs')) ?>">API</a>
        </span>
    </div>
</footer>

<script src="<?= e(asset('js/app.js')) ?>"></script>
<?php foreach ($pageScripts as $src): ?><script src="<?= e($src) ?>"></script><?php endforeach; ?>
</body>
</html>
