// Potvrda opasnih radnji: <form data-confirm="Poruka ...">
document.addEventListener('submit', function (event) {
    var message = event.target.getAttribute && event.target.getAttribute('data-confirm');
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});

// Uklanjanje jedne osobne obavijesti (gumb ✕) bez ponovnog učitavanja stranice.
// Bez JavaScripta obrazac se šalje normalno i poslužitelj vraća korisnika na popis.
document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form.classList || !form.classList.contains('notification-dismiss') || !window.fetch) { return; }
    event.preventDefault();
    var item = form.closest('.notification');
    var button = form.querySelector('button');
    button.disabled = true;

    fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' })
        .then(function (res) {
            if (res.status !== 204 && res.status !== 404) { throw new Error('HTTP ' + res.status); }   // 404 = već uklonjena
            removeItem(item);
        })
        .catch(function () { form.submit(); });   // ako fetch ne uspije, klasično slanje obrasca

    function removeItem(el) {
        var list = el.parentNode;
        var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduce || !el.animate) { done(); return; }
        // 1) izblijedi i klizni udesno, 2) sklopi visinu da se ostale obavijesti glatko pomaknu gore
        el.animate([{ opacity: 1, transform: 'none' }, { opacity: 0, transform: 'translateX(24px)' }], { duration: 180, easing: 'ease-in' })
            .onfinish = function () {
                el.style.opacity = '0';
                var h = el.offsetHeight, cs = getComputedStyle(el);
                el.animate([
                    { height: h + 'px', marginTop: cs.marginTop, paddingTop: cs.paddingTop, paddingBottom: cs.paddingBottom, borderWidth: cs.borderTopWidth },
                    { height: '0px', marginTop: '0px', paddingTop: '0px', paddingBottom: '0px', borderWidth: '0px' }
                ], { duration: 200, easing: 'ease-out' }).onfinish = done;
            };
        function done() {
            if (el.hasAttribute('data-counted')) { decrementTab(el); }
            el.remove();
            if (!list || list.querySelector('.notification')) { return; }
            if (list.hasAttribute('data-empty-text')) {
                showEmpty(list);   // prozorčić: umjesto popisa poruka "Nemate obavijesti."
            } else {
                window.location.href = window.location.pathname;   // stranica: prazno stanje ili sljedeća stranica
            }
        }
    }
});

// Smanji brojač na kartici prozorčića ("Za mene 4" / "Novosti 2") kad se makne neviđena stavka.
function decrementTab(item) {
    var section = item.closest('.notif-body');
    var tab = section && document.querySelector('.notif-tab[aria-controls="' + section.id + '"]');
    var count = tab && tab.querySelector('.notif-tab-count');
    if (!count) { return; }
    var n = parseInt(count.textContent, 10) - 1;
    if (n > 0) { count.textContent = n; } else { count.remove(); }
}

function showEmpty(list) {
    var p = document.createElement('p');
    p.className = 'notif-empty';
    p.textContent = list.getAttribute('data-empty-text');
    var section = list.closest('.notif-body');
    list.replaceWith(p);
    var clear = section && section.querySelector('.notification-clear');
    if (clear) { clear.remove(); }
}

// "Obriši sve" u prozorčiću: briše bez ponovnog učitavanja (potvrda ide preko data-confirm iznad).
document.addEventListener('submit', function (event) {
    var form = event.target;
    if (event.defaultPrevented || !form.classList || !form.classList.contains('notification-clear') || !window.fetch) { return; }
    event.preventDefault();
    fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' })
        .then(function (res) {
            if (res.status !== 204) { throw new Error('HTTP ' + res.status); }
            var list = form.closest('.notif-body').querySelector('.notif-list');
            if (list) { showEmpty(list); } else { form.remove(); }
        })
        .catch(function () { form.submit(); });
});

// Prozorčić sa zvoncem: kartice "Za mene" / "Novosti", označavanje pročitanih pri otvaranju, položaj na mobitelu.
(function () {
    var menu = document.querySelector('details.notif-menu');
    if (!menu) { return; }
    var tabs = menu.querySelectorAll('.notif-tab');
    var panel = menu.querySelector('.notif-panel');

    function select(tab) {
        tabs.forEach(function (t) {
            var on = t === tab;
            t.setAttribute('aria-selected', on ? 'true' : 'false');
            t.tabIndex = on ? 0 : -1;
            document.getElementById(t.getAttribute('aria-controls')).hidden = !on;
        });
    }
    tabs.forEach(function (t, i) {
        t.addEventListener('click', function () { select(t); });
        t.addEventListener('keydown', function (e) {   // strelice lijevo/desno između kartica
            if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') { return; }
            var next = tabs[(i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
            select(next); next.focus();
        });
    });
    select(tabs[0]);   // bez JavaScripta obje kartice ostaju vidljive jedna ispod druge

    var marked = false;
    menu.addEventListener('toggle', function () {
        if (!menu.open) {
            // Pri zatvaranju makni oznaku "nepročitano" s već viđenih obavijesti.
            if (marked) { menu.querySelectorAll('.notif-item.is-unread').forEach(function (li) { li.classList.remove('is-unread'); }); }
            return;
        }
        if (window.matchMedia('(max-width: 640px)').matches) {   // na mobitelu odmah ispod zaglavlja (koje može biti u dva reda)
            panel.style.top = (document.querySelector('.site-header').getBoundingClientRect().bottom + 8) + 'px';
        } else {
            panel.style.top = '';
        }
        if (marked || menu.getAttribute('data-unread') === '0' || !window.fetch) { return; }
        marked = true;
        var token = menu.querySelector('input[name="_csrf"]');
        var body = new FormData();
        if (token) { body.append('_csrf', token.value); }
        fetch(menu.getAttribute('data-read-url'), { method: 'POST', body: body, headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' })
            .then(function (res) {
                if (res.status !== 204) { return; }
                var badge = menu.querySelector('summary .count-badge');
                if (badge) { badge.remove(); }
                menu.querySelector('summary').setAttribute('aria-label', 'Obavijesti');
                menu.setAttribute('data-unread', '0');
            });
    });
})();

// Odobravanje pitanja na stranici uređivanja kviza bez ponovnog učitavanja ("Odobri", "Ukloni odobrenje",
// "Odobri odabrana", "Odobri sva"). Poslužitelj vraća popis odobrenih ID-jeva i stanje se prikaže na mjestu.
// Bez JavaScripta obrasci se šalju normalno, a poslužitelj vraća na isto pitanje (sidro #pitanje-N).
(function () {
    var section = document.querySelector('[data-questions]');
    if (!section || !window.fetch) { return; }
    var tools = section.querySelector('[data-approval-tools]');
    var status = section.querySelector('[data-approval-status]');
    var bulkButton = section.querySelector('[data-bulk-button]');
    var selectedCount = section.querySelector('[data-selected-count]');
    var boxes = function () { return section.querySelectorAll('.q-select input'); };
    var statusTimer;

    // Ljepljiva traka stoji točno ispod zaglavlja (koje je na mobitelu u dva reda).
    var header = document.querySelector('.site-header');
    function headerOffset() {
        if (header) { section.style.setProperty('--header-h', header.offsetHeight + 'px'); }
    }
    headerOffset();
    window.addEventListener('resize', headerOffset);

    function say(text) {
        status.textContent = text;
        clearTimeout(statusTimer);
        statusTimer = setTimeout(function () { status.textContent = ''; }, 4000);
    }

    function syncSelection() {
        var n = 0;
        boxes().forEach(function (box) {
            box.closest('.question-item').classList.toggle('is-selected', box.checked);
            if (box.checked) { n++; }
        });
        selectedCount.textContent = n > 0 ? ' (' + n + ')' : '';
        bulkButton.disabled = n === 0;
    }

    function apply(data) {
        var approved = {};
        data.approved.forEach(function (id) { approved[id] = true; });
        section.querySelectorAll('.question-item[data-question-id]').forEach(function (item) {
            var ok = !!approved[item.getAttribute('data-question-id')];
            var badge = item.querySelector('[data-approval-badge]');
            badge.textContent = ok ? 'Odobreno' : 'Čeka odobrenje';
            badge.className = 'badge ' + (ok ? 'badge-ok' : 'badge-warn');
            var toggle = item.querySelector('form.js-approval');
            toggle.querySelector('input[name="approved"]').value = ok ? '0' : '1';
            toggle.querySelector('button').textContent = ok ? 'Ukloni odobrenje' : 'Odobri';
            var select = item.querySelector('.q-select');
            var box = select.querySelector('input');
            select.hidden = ok;
            box.disabled = ok;
            if (ok) { box.checked = false; }
        });
        section.querySelector('[data-approved-count]').textContent = data.counts.approved;
        section.querySelector('[data-total-count]').textContent = data.counts.total;
        tools.hidden = data.counts.approved >= data.counts.total;
        syncSelection();
    }

    section.addEventListener('change', function (e) {
        if (e.target.closest('.q-select')) { syncSelection(); }
    });

    section.addEventListener('submit', function (event) {
        var form = event.target;
        if (event.defaultPrevented || !form.classList.contains('js-approval')) { return; }
        event.preventDefault();
        var buttons = section.querySelectorAll('form.js-approval button');
        buttons.forEach(function (b) { b.disabled = true; });
        // FormData(form) pokupi i kvačice izvan obrasca (atribut form="bulk-approve")
        fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' })
            .then(function (res) {
                return res.json().then(function (data) {
                    if (!res.ok) { throw new Error(data.error || 'HTTP ' + res.status); }
                    return data;
                });
            })
            .then(function (data) {
                buttons.forEach(function (b) { b.disabled = false; });
                apply(data);
                say('✓ ' + data.message);
            })
            .catch(function () {
                buttons.forEach(function (b) { b.disabled = false; });
                form.submit();   // ako fetch ne uspije, klasično slanje obrasca (vraća na isto mjesto)
            });
    });

    syncSelection();
})();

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
