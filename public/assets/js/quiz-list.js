// Popis kvizova preko vlastitog API-ja (GET /api/v1/kvizovi).
// Bez JavaScripta stranica radi i dalje jer poslužitelj iscrtava isti popis.
(function () {
    var box = document.getElementById('quiz-results');
    var form = document.querySelector('form.filter-bar');
    if (!box || !form) {
        return;
    }
    var apiUrl = box.getAttribute('data-api');
    var pageUrl = box.getAttribute('data-base');
    var perPage = 6;

    // Pomoćna funkcija za stvaranje elementa. textContent (a ne innerHTML) štiti od XSS-a.
    function element(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (text !== undefined) {
            node.textContent = text;
        }
        return node;
    }

    function formatDate(iso) {
        var date = new Date(iso);
        return date.getDate() + '.' + (date.getMonth() + 1) + '.' + date.getFullYear() + '.';
    }

    // Parametri pretrage iz obrasca, npr. q=rim&kategorija=2&page=2
    function searchParams(page) {
        var params = new URLSearchParams();
        var text = form.elements.q.value.trim();
        if (text !== '') {
            params.set('q', text);
        }
        if (form.elements.kategorija.value !== '') {
            params.set('kategorija', form.elements.kategorija.value);
        }
        if (form.elements.sort.value !== 'najnoviji') {
            params.set('sort', form.elements.sort.value);
        }
        if (friendsFirstChecked()) {
            params.set('prijatelji', '1');
        }
        if (page > 1) {
            params.set('page', page);
        }
        return params;
    }

    function friendsFirstChecked() {
        return form.elements.prijatelji !== undefined && form.elements.prijatelji.checked;
    }

    // Javni API ne zna tko je prijavljen. Kad popis ovisi o korisniku ("Prijatelji prvo"
    // ili kvizovi samo za prijatelje), stranicu iscrtava poslužitelj.
    function needsServer() {
        return friendsFirstChecked() || box.getAttribute('data-server') === '1';
    }

    function quizCard(quiz) {
        var card = element('article', 'card quiz-card');
        if (quiz.image_url) {
            var image = element('img', 'quiz-thumb');
            image.src = quiz.image_url;
            image.alt = '';
            image.loading = 'lazy';
            card.appendChild(image);
        }
        var body = element('div', 'quiz-card-body');

        var badges = element('p', 'meta');
        badges.appendChild(element('span', 'badge', quiz.category.name));
        if (quiz.is_daily) {
            badges.appendChild(document.createTextNode(' '));
            badges.appendChild(element('span', 'badge badge-accent', 'Danas'));
        }
        body.appendChild(badges);

        var title = element('h3');
        var link = element('a', null, quiz.title);
        link.href = pageUrl + '/' + quiz.id;
        title.appendChild(link);
        body.appendChild(title);
        body.appendChild(element('p', null, quiz.summary));

        var rating = element('p', 'meta rating-line');
        if (quiz.rating.count > 0) {
            rating.appendChild(element('span', 'stars', '★'));
            rating.appendChild(element('strong', null, quiz.rating.average.toFixed(1).replace('.', ',')));
            rating.appendChild(element('span', 'muted', '(' + quiz.rating.count + ')'));
        } else {
            rating.appendChild(element('span', 'muted', 'Još nije ocijenjen'));
        }
        rating.appendChild(element('span', 'muted', '· riješeno ' + quiz.attempt_count + '×'));
        body.appendChild(rating);

        var info = quiz.question_count + ' pitanja · autor: ' + quiz.author;
        if (quiz.published_at) {
            info += ' · ' + formatDate(quiz.published_at);
        }
        body.appendChild(element('p', 'meta muted', info));

        card.appendChild(body);
        return card;
    }

    function pagination(meta) {
        var nav = element('nav', 'pagination');
        nav.setAttribute('aria-label', 'Straničenje');

        function addLink(page, label) {
            var link = element('a', null, label);
            link.href = '?' + searchParams(page).toString();
            link.setAttribute('data-page', page);
            nav.appendChild(link);
        }
        if (meta.page > 1) {
            addLink(meta.page - 1, '« Prethodna');
        }
        for (var page = 1; page <= meta.pages; page++) {
            if (page === meta.page) {
                var current = element('span', 'current', String(page));
                current.setAttribute('aria-current', 'page');
                nav.appendChild(current);
            } else {
                addLink(page, String(page));
            }
        }
        if (meta.page < meta.pages) {
            addLink(meta.page + 1, 'Sljedeća »');
        }
        return nav;
    }

    function showResults(json) {
        box.innerHTML = '';
        box.appendChild(element('p', 'muted', 'Pronađeno kvizova: ' + json.meta.total));

        if (json.data.length === 0) {
            var filtered = form.elements.q.value.trim() !== '' || form.elements.kategorija.value !== '';
            var empty = element('div', 'card empty');
            var message = element('p');
            message.appendChild(element('strong', null, 'Nema rezultata. '));
            message.appendChild(document.createTextNode(filtered
                ? 'Pokušajte s drugim ključnim riječima ili kategorijom.'
                : 'Još nema objavljenih kvizova.'));
            empty.appendChild(message);
            box.appendChild(empty);
            return;
        }
        var grid = element('div', 'quiz-grid');
        json.data.forEach(function (quiz) {
            grid.appendChild(quizCard(quiz));
        });
        box.appendChild(grid);
        if (json.meta.pages > 1) {
            box.appendChild(pagination(json.meta));
        }
    }

    function showError() {
        box.innerHTML = '';
        var alert = element('div', 'alert alert-error', 'Popis kvizova trenutno nije dostupan. Pokušajte ponovno za nekoliko trenutaka.');
        alert.setAttribute('role', 'alert');
        box.appendChild(alert);
    }

    // Učitaj zadanu stranicu popisa.
    function loadPage(page) {
        var params = searchParams(page);
        var query = params.toString();
        var address = pageUrl + (query ? '?' + query : '');
        if (needsServer()) {
            window.location.href = address;
            return;
        }
        params.set('per_page', perPage);
        fetch(apiUrl + '?' + params.toString(), { headers: { 'Accept': 'application/json' } })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.json();
            })
            .then(function (json) {
                showResults(json);
                history.replaceState(null, '', address);   // adresa u pregledniku prati filtre (može se kopirati)
            })
            .catch(showError);
    }

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        loadPage(1);
    });
    form.elements.kategorija.addEventListener('change', function () { loadPage(1); });
    form.elements.sort.addEventListener('change', function () { loadPage(1); });
    if (form.elements.prijatelji) {
        form.elements.prijatelji.addEventListener('change', function () {
            window.location.href = pageUrl + '?' + searchParams(1).toString();   // uvijek preko poslužitelja
        });
    }

    // Klik na broj stranice učitava tu stranicu preko API-ja.
    box.addEventListener('click', function (event) {
        var link = event.target.closest('.pagination a');
        if (!link) {
            return;
        }
        event.preventDefault();
        var page = link.getAttribute('data-page') || new URL(link.href).searchParams.get('page') || '1';
        loadPage(parseInt(page, 10));
    });
})();
