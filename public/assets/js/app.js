// Zajednički JavaScript za sve stranice. Svaki dio radi i bez JavaScripta (obrasci se tada šalju normalno).

// Potvrda opasnih radnji: <form data-confirm="Poruka ...">
document.addEventListener('submit', function (event) {
    var message = event.target.getAttribute('data-confirm');
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});

// Šalje obrazac u pozadini (fetch). Poslužitelj prepozna zaglavlje X-Requested-With i vrati 204 umjesto preusmjeravanja.
function sendInBackground(form) {
    return fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        headers: { 'X-Requested-With': 'fetch' },
        credentials: 'same-origin'
    });
}

// Umjesto praznog popisa prikaži poruku (npr. "Nemate obavijesti.") i makni gumb "Obriši sve".
function showEmpty(list) {
    var message = document.createElement('p');
    message.className = 'notif-empty';
    message.textContent = list.getAttribute('data-empty-text');
    var section = list.closest('.notif-body');
    list.replaceWith(message);
    var clearForm = section && section.querySelector('.notification-clear');
    if (clearForm) {
        clearForm.remove();
    }
}

// Smanji broj na kartici "Za mene" / "Novosti" kad se makne nepročitana stavka.
function decreaseTabCount(item) {
    var section = item.closest('.notif-body');
    var tab = section && document.querySelector('.notif-tab[aria-controls="' + section.id + '"]');
    var count = tab && tab.querySelector('.notif-tab-count');
    if (!count) {
        return;
    }
    var number = parseInt(count.textContent, 10) - 1;
    if (number > 0) {
        count.textContent = number;
    } else {
        count.remove();
    }
}

// Gumb ✕: ukloni jednu obavijest bez ponovnog učitavanja stranice.
document.addEventListener('submit', function (event) {
    var form = event.target;
    if (event.defaultPrevented || !form.classList.contains('notification-dismiss')) {
        return;
    }
    event.preventDefault();
    var item = form.closest('.notification');
    var list = item.parentNode;

    sendInBackground(form)
        .then(function (response) {
            // 404 znači da je obavijest već uklonjena (npr. u drugoj kartici preglednika)
            if (response.status !== 204 && response.status !== 404) {
                throw new Error('HTTP ' + response.status);
            }
            if (item.hasAttribute('data-counted')) {
                decreaseTabCount(item);
            }
            item.remove();
            if (list.querySelector('.notification')) {
                return;
            }
            if (list.hasAttribute('data-empty-text')) {
                showEmpty(list);                                      // prozorčić sa zvoncem
            } else {
                window.location.href = window.location.pathname;    // stranica s obavijestima
            }
        })
        .catch(function () {
            form.submit();   // ako fetch ne uspije, obrazac se pošalje normalno
        });
});

// "Obriši sve" u prozorčiću (potvrdu već traži data-confirm iznad).
document.addEventListener('submit', function (event) {
    var form = event.target;
    if (event.defaultPrevented || !form.classList.contains('notification-clear')) {
        return;
    }
    event.preventDefault();
    sendInBackground(form)
        .then(function (response) {
            if (response.status !== 204) {
                throw new Error('HTTP ' + response.status);
            }
            var list = form.closest('.notif-body').querySelector('.notif-list');
            if (list) {
                showEmpty(list);
            } else {
                form.remove();
            }
        })
        .catch(function () {
            form.submit();
        });
});

// Prozorčić sa zvoncem: kartice "Za mene" / "Novosti" i označavanje obavijesti pročitanima pri otvaranju.
(function () {
    var menu = document.querySelector('details.notif-menu');
    if (!menu) {
        return;
    }
    var tabs = menu.querySelectorAll('.notif-tab');

    function showTab(selected) {
        tabs.forEach(function (tab) {
            var isSelected = tab === selected;
            tab.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            document.getElementById(tab.getAttribute('aria-controls')).hidden = !isSelected;
        });
    }
    tabs.forEach(function (tab) {
        tab.addEventListener('click', function () { showTab(tab); });
    });
    showTab(tabs[0]);   // bez JavaScripta obje kartice su vidljive jedna ispod druge

    var alreadyMarked = false;
    menu.addEventListener('toggle', function () {
        if (!menu.open) {
            // pri zatvaranju makni oznaku "nepročitano" s upravo viđenih obavijesti
            if (alreadyMarked) {
                menu.querySelectorAll('.notif-item.is-unread').forEach(function (item) {
                    item.classList.remove('is-unread');
                });
            }
            return;
        }
        if (alreadyMarked || menu.getAttribute('data-unread') === '0') {
            return;
        }
        alreadyMarked = true;
        var body = new FormData();
        body.append('_csrf', menu.querySelector('input[name="_csrf"]').value);
        fetch(menu.getAttribute('data-read-url'), {
            method: 'POST',
            body: body,
            headers: { 'X-Requested-With': 'fetch' },
            credentials: 'same-origin'
        }).then(function (response) {
            if (response.status !== 204) {
                return;
            }
            var badge = menu.querySelector('summary .count-badge');
            if (badge) {
                badge.remove();
            }
            menu.querySelector('summary').setAttribute('aria-label', 'Obavijesti');
            menu.setAttribute('data-unread', '0');
        });
    });
})();

// Uređivanje kviza: na gumbu "Odobri odabrana (n)" piše koliko je pitanja označeno kvačicom.
(function () {
    var form = document.getElementById('bulk-approve');
    if (!form) {
        return;
    }
    var button = form.querySelector('button');
    var boxes = document.querySelectorAll('input[form="bulk-approve"]');

    function updateCount() {
        var checked = 0;
        boxes.forEach(function (box) {
            if (box.checked) {
                checked++;
            }
        });
        button.textContent = 'Odobri odabrana' + (checked > 0 ? ' (' + checked + ')' : '');
        button.disabled = checked === 0;
    }
    boxes.forEach(function (box) {
        box.addEventListener('change', updateCount);
    });
    updateCount();
})();

// Tamni / svijetli način rada. Dok korisnik ne odabere, vrijedi postavka operativnog sustava.
// Izbor se pamti u localStorage, a primjenjuje se već u <head> (vidi layout.php) da stranica ne bljesne.
(function () {
    var button = document.getElementById('theme-toggle');
    if (!button) {
        return;
    }
    var root = document.documentElement;
    var systemDark = window.matchMedia('(prefers-color-scheme: dark)');

    function isDark() {
        var theme = root.getAttribute('data-theme');
        return theme ? theme === 'dark' : systemDark.matches;
    }
    function updateButton() {
        var dark = isDark();
        button.setAttribute('aria-pressed', dark ? 'true' : 'false');
        button.querySelector('.theme-icon').textContent = dark ? '☀️' : '🌙';
        button.querySelector('.sr-only').textContent = dark ? 'Svijetli način rada' : 'Tamni način rada';
        button.title = dark ? 'Prebaci na svijetli način' : 'Prebaci na tamni način';
    }
    button.addEventListener('click', function () {
        var next = isDark() ? 'light' : 'dark';
        root.setAttribute('data-theme', next);
        try {
            localStorage.setItem('theme', next);
        } catch (e) {
            // privatni način preglednika: izbor se samo ne zapamti
        }
        updateButton();
    });
    systemDark.addEventListener('change', updateButton);
    updateButton();
})();

// Padajući izbornici u zaglavlju (<details>) zatvaraju se klikom izvan njih i tipkom Escape.
(function () {
    var menus = document.querySelectorAll('details.nav-menu');

    function closeMenus(except) {
        menus.forEach(function (menu) {
            if (menu !== except) {
                menu.removeAttribute('open');
            }
        });
    }
    document.addEventListener('click', function (event) {
        closeMenus(event.target.closest('details.nav-menu'));
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeMenus(null);
        }
    });
})();
