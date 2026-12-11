// Potvrda opasnih radnji: <form data-confirm="Poruka ...">
document.addEventListener('submit', function (event) {
    var message = event.target.getAttribute && event.target.getAttribute('data-confirm');
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});

// Tamni / svijetli način rada. Bez izbora korisnika vrijedi postavka operativnog sustava;
// izbor se pamti u localStorage (postavlja se već u <head>, vidi layout.php).
(function () {
    var btn = document.getElementById('theme-toggle');
    if (!btn) { return; }
    var root = document.documentElement;
    var media = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;

    function isDark() {
        var t = root.getAttribute('data-theme');
        return t ? t === 'dark' : !!(media && media.matches);
    }
    function sync() {
        var dark = isDark();
        btn.setAttribute('aria-pressed', dark ? 'true' : 'false');
        btn.querySelector('.theme-icon').textContent = dark ? '☀️' : '🌙';
        btn.querySelector('.sr-only').textContent = dark ? 'Svijetli način rada' : 'Tamni način rada';
        btn.title = dark ? 'Prebaci na svijetli način' : 'Prebaci na tamni način';
    }
    btn.addEventListener('click', function () {
        var next = isDark() ? 'light' : 'dark';
        root.setAttribute('data-theme', next);
        try { localStorage.setItem('theme', next); } catch (e) { /* nije bitno */ }
        sync();
    });
    if (media && media.addEventListener) { media.addEventListener('change', sync); }
    sync();
})();

// Padajući izbornici u zaglavlju (<details>): zatvaraju se klikom izvan njih i tipkom Escape.
(function () {
    var menus = document.querySelectorAll('details.nav-menu');
    if (!menus.length) { return; }
    function closeAll(except) {
        menus.forEach(function (m) { if (m !== except) { m.removeAttribute('open'); } });
    }
    document.addEventListener('click', function (e) {
        var inside = e.target.closest && e.target.closest('details.nav-menu');
        closeAll(inside);
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            var open = document.querySelector('details.nav-menu[open]');
            closeAll(null);
            if (open) { open.querySelector('summary').focus(); }
        }
    });
})();
