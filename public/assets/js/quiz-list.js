// Popis kvizova preko vlastitog API-ja (GET /api/v1/kvizovi).
// Bez JavaScripta stranica radi i dalje (poslužitelj iscrtava isti popis), pa je ovo progresivno poboljšanje.
(function () {
    'use strict';
    var box = document.getElementById('quiz-results');
    var form = document.querySelector('form.filter-bar');
    if (!box || !form || !window.fetch) {
        return;
    }
    var API = box.getAttribute('data-api');
    var BASE = box.getAttribute('data-base');
    var PER_PAGE = 6;

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined && text !== null) { node.textContent = text; } // textContent: zaštita od XSS-a
        return node;
    }

    function formatDate(iso) {
        if (!iso) { return ''; }
        var d = new Date(iso);
        return d.getDate() + '.' + (d.getMonth() + 1) + '.' + d.getFullYear() + '.';
    }

    function card(q) {
        var art = el('article', 'card quiz-card');
        if (q.image_url) {
            var img = el('img', 'quiz-thumb');
            img.src = q.image_url; img.alt = ''; img.loading = 'lazy';
            art.appendChild(img);
        }
        var body = el('div', 'quiz-card-body');
        var meta = el('p', 'meta');
        meta.appendChild(el('span', 'badge', q.category.name));
        if (q.is_daily) { meta.appendChild(document.createTextNode(' ')); meta.appendChild(el('span', 'badge badge-accent', 'Danas')); }
        body.appendChild(meta);
        var h = el('h3');
        var a = el('a', null, q.title);
        a.href = BASE + '/' + q.id;
        h.appendChild(a);
        body.appendChild(h);
        body.appendChild(el('p', null, q.summary));
        var rate = el('p', 'meta rating-line');
        if (q.rating && q.rating.count > 0) {
            var star = el('span', 'stars', '★');
            star.setAttribute('aria-hidden', 'true');
            rate.appendChild(star);
            rate.appendChild(document.createTextNode(' '));
            rate.appendChild(el('strong', null, q.rating.average.toFixed(1).replace('.', ',')));
            rate.appendChild(el('span', 'muted', ' (' + q.rating.count + ')'));
            rate.appendChild(el('span', 'sr-only', 'prosječna ocjena ' + q.rating.average + ' od 5'));
        } else {
            rate.appendChild(el('span', 'muted', 'Još nije ocijenjen'));
        }
        rate.appendChild(el('span', 'muted', ' · riješeno ' + (q.attempt_count || 0) + '×'));
        body.appendChild(rate);
        body.appendChild(el('p', 'meta muted', q.question_count + ' pitanja · autor: ' + q.author +
            (q.published_at ? ' · ' + formatDate(q.published_at) : '')));
        art.appendChild(body);
        return art;
    }

    function pagination(meta) {
        var nav = el('nav', 'pagination');
        nav.setAttribute('aria-label', 'Straničenje');
        if (meta.pages <= 1) { return nav; }
        function link(page, label, rel) {
            var a = el('a', null, label);
            a.href = '?' + paramsFor(page).toString();
            a.setAttribute('data-page', page);
            if (rel) { a.rel = rel; }
            nav.appendChild(a);
        }
        if (meta.page > 1) { link(meta.page - 1, '« Prethodna', 'prev'); }
        for (var p = 1; p <= meta.pages; p++) {
            if (p === meta.page) {
                var cur = el('span', 'current', String(p));
                cur.setAttribute('aria-current', 'page');
                nav.appendChild(cur);
            } else {
                link(p, String(p));
            }
        }
        if (meta.page < meta.pages) { link(meta.page + 1, 'Sljedeća »', 'next'); }
        return nav;
    }

    function paramsFor(page) {
        var params = new URLSearchParams();
        var q = form.elements.q.value.trim();
        var cat = form.elements.kategorija.value;
        if (q) { params.set('q', q); }
        if (cat) { params.set('kategorija', cat); }
        var sort = form.elements.sort ? form.elements.sort.value : '';
        if (sort && sort !== 'najnoviji') { params.set('sort', sort); }
        if (friendsFirst()) { params.set('prijatelji', '1'); }
        if (page > 1) { params.set('page', page); }
        return params;
    }

    // "Prijatelji prvo" ovisi o prijavljenom korisniku, a javni API je bez sesije,
    // pa tada popis iscrtava poslužitelj (obično učitavanje stranice).
    function friendsFirst() {
        return !!(form.elements.prijatelji && form.elements.prijatelji.checked);
    }

    // Isto vrijedi kad korisnik vidi i kvizove "samo za prijatelje" (data-server): javni API ih ne vraća.
    function serverRender() {
        return friendsFirst() || box.getAttribute('data-server') === '1';
    }

    function render(json) {
        var filtered = form.elements.q.value.trim() !== '' || form.elements.kategorija.value !== '';
        box.innerHTML = '';
        var count = el('p', 'muted', 'Pronađeno kvizova: ');
        count.appendChild(el('span', null, String(json.meta.total)));
        box.appendChild(count);

        if (json.data.length === 0) {
            var empty = el('div', 'card empty');
            var p = el('p');
            p.appendChild(el('strong', null, 'Nema rezultata. '));
            p.appendChild(document.createTextNode(filtered
                ? 'Pokušajte s drugim ključnim riječima ili kategorijom.'
                : 'Još nema objavljenih kvizova.'));
            empty.appendChild(p);
            box.appendChild(empty);
            return;
        }
        var grid = el('div', 'quiz-grid');
        json.data.forEach(function (q) { grid.appendChild(card(q)); });
        box.appendChild(grid);
        box.appendChild(pagination(json.meta));
    }

    function showError() {
        var alert = el('div', 'alert alert-error', 'Popis kvizova trenutno nije dostupan. Pokušajte ponovno za nekoliko trenutaka.');
        alert.setAttribute('role', 'alert');
        box.innerHTML = '';
        box.appendChild(alert);
    }

    function load(page, push) {
        var params = paramsFor(page);
        if (serverRender()) {
            var qs = params.toString();
            window.location.href = BASE + (qs ? '?' + qs : '');
            return;
        }
        var apiParams = new URLSearchParams(params);
        apiParams.set('per_page', PER_PAGE);
        box.setAttribute('aria-busy', 'true');

        fetch(API + '?' + apiParams.toString(), { headers: { 'Accept': 'application/json' } })
            .then(function (res) {
                if (!res.ok) { throw new Error('HTTP ' + res.status); }
                return res.json();
            })
            .then(function (json) {
                if (!json || !Array.isArray(json.data) || !json.meta) { throw new Error('Neočekivan odgovor'); }
                render(json);
                if (push) {
                    var qs = params.toString();
                    history.pushState({ page: page }, '', BASE + (qs ? '?' + qs : ''));
                }
            })
            .catch(showError)
            .finally(function () { box.removeAttribute('aria-busy'); });
    }

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        load(1, true);
    });
    form.elements.kategorija.addEventListener('change', function () { load(1, true); });
    if (form.elements.sort) { form.elements.sort.addEventListener('change', function () { load(1, true); }); }
    if (form.elements.prijatelji) {
        // Isključivanje kvačice: učitaj običan popis (bez parametra prijatelji).
        form.elements.prijatelji.addEventListener('change', function () {
            if (friendsFirst()) { load(1, true); return; }
            var qs = paramsFor(1).toString();
            window.location.href = BASE + (qs ? '?' + qs : '');
        });
    }

    box.addEventListener('click', function (e) {
        var a = e.target.closest('a[data-page], .pagination a');
        if (!a || !box.contains(a)) { return; }
        var page = parseInt(a.getAttribute('data-page') || new URL(a.href).searchParams.get('page') || '1', 10);
        e.preventDefault();
        load(page, true);
        box.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    window.addEventListener('popstate', function () {
        var params = new URLSearchParams(location.search);
        form.elements.q.value = params.get('q') || '';
        form.elements.kategorija.value = params.get('kategorija') || '';
        if (form.elements.sort) { form.elements.sort.value = params.get('sort') || 'najnoviji'; }
        if (form.elements.prijatelji) { form.elements.prijatelji.checked = params.get('prijatelji') === '1'; }
        load(parseInt(params.get('page') || '1', 10), false);
    });
})();
