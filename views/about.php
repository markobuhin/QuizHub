<article class="card">
    <h1>O projektu</h1>
    <p><strong><?= e(config('app.name')) ?></strong> je web aplikacija za izradu i rješavanje kvizova, izrađena u PHP-u
       s MySQL/MariaDB bazom kao semestralni projekt iz kolegija <em>Napredno web projektiranje web servisa</em>.</p>
    <p>Kreatori objavljuju kvizove s tri vrste pitanja (jedan točan odgovor, više točnih odgovora, nadopunjavanje).
       Registrirani korisnici rješavaju kvizove, po potrebi uz vremensko ograničenje, prate svoje rezultate
       i natječu se na rang listama.</p>

    <h2>Korisničke uloge</h2>
    <ul>
        <li><strong>Posjetitelj:</strong> pregled objavljenih kvizova, obavijesti i rang lista.</li>
        <li><strong>Registrirani korisnik:</strong> rješavanje kvizova, povijest rezultata, upravljanje vlastitim profilom
            i slanje zahtjeva za ulogu kreatora.</li>
        <li><strong>Kreator (urednik):</strong> sve što i korisnik, plus izrada i uređivanje vlastitih kvizova i pitanja,
            uvoz pitanja iz vanjskog servisa i pristup API-ju tokenom.</li>
        <li><strong>Administrator:</strong> upravljanje svim kvizovima, kategorijama, obavijestima, korisnicima i ulogama
            te odobravanje zahtjeva za ulogu kreatora.</li>
    </ul>

    <h2>Tehnologije i servisi</h2>
    <ul>
        <li>PHP 8.1+ (vlastita MVC struktura, bez frameworka), MySQL/MariaDB, PDO s pripremljenim upitima</li>
        <li>Vlastiti REST API <code>/api/v1</code> (JSON, uz <code>?format=xml</code> i XML) s autentifikacijom tokenom.
            Popis kvizova na ovoj stranici učitava se preko njega.
            Interaktivna dokumentacija (OpenAPI 3.1 + Swagger UI): <a href="<?= e(url('/api/docs')) ?>">API dokumentacija</a>.</li>
        <li>Vanjski servis <a href="https://opentdb.com" rel="noopener" target="_blank">Open Trivia DB</a> za uvoz pitanja</li>
        <li>Quill (uređivač obogaćenog teksta)</li>
    </ul>
</article>
