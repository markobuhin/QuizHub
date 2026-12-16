# Objašnjenje koda

Ovaj dokument objašnjava kako je QuizHub napisan: od trenutka kad preglednik pošalje zahtjev do odgovora,
koje datoteke sudjeluju i zašto su napisane baš tako. Lokalno ga možete čitati i u pregledniku:
**`docs/objasnjenje-koda.html`** (izrađuje se naredbom `php bin/docs-html.php`).

Povezani dokumenti: [DIJAGRAMI.md](DIJAGRAMI.md) (dijagrami i opis po ulogama), [ER-dijagram.md](ER-dijagram.md) (baza),
[API.md](API.md) (REST API), [VANJSKI-SERVIS.md](VANJSKI-SERVIS.md) (Open Trivia DB), [TESTOVI.md](TESTOVI.md).

Sadržaj:
1. Ukratko
2. Struktura mapa
3. Put zahtjeva: od preglednika do kontrolera
4. Router i CSRF zaštita
5. Kontroleri i provjera ovlasti
6. Prikaz: predlošci, layout, poruke
7. Baza podataka i modeli
8. Provjera unosa i čišćenje podataka
9. Primjer od početka do kraja: novi kviz s pitanjima
10. Rješavanje kviza i bodovanje
11. Društveni dio: prijatelji, izazovi, obavijesti
12. Kviz dana
13. Vlastiti REST API
14. Vanjski servis Open Trivia DB
15. JavaScript
16. CSS i tamna tema
17. Testovi i pomoćne skripte
18. Sigurnost: gdje je što u kodu
19. Kako dodati novu funkciju
20. Pojmovnik

---

## 1. Ukratko

- **PHP 8.1+ bez frameworka i bez Composera.** Sve osnovne dijelove (usmjeravanje, prijava, validacija, prikaz) projekt ima sam, u mapi `src/Core/`. Tako se vidi kako takve stvari rade „ispod haube”.
- **MVC podjela:** *modeli* (`src/Models/`) rade s bazom, *kontroleri* (`src/Controllers/`) odlučuju što se događa, a *predlošci* (`views/`) prikazuju HTML.
- **Jedna ulazna točka** (front controller): svaki zahtjev prolazi kroz `public/index.php`.
- **Baza je MySQL/MariaDB**, pristup isključivo preko PDO-a i pripremljenih upita.
- **JavaScript je samo poboljšanje:** sve radi i bez njega (obični obrasci), a s njim su neke radnje brže i bez osvježavanja stranice.

## 2. Struktura mapa

| Mapa / datoteka | Što sadrži |
|---|---|
| `public/` | jedina mapa dostupna s weba: `index.php`, `assets/` (CSS, JS), `uploads/` (slike kvizova) |
| `public/index.php` | ulazna točka i **popis svih ruta** |
| `src/bootstrap.php` | pokretanje: autoloader, `.env`, sesija, obrada grešaka |
| `src/helpers.php` | male globalne funkcije: `e()`, `url()`, `redirect()`, `post()`, `config()`... |
| `src/Core/` | „mini framework”: Router, Auth, Csrf, Database, View, Validator, Flash, Paginator, Env, HtmlSanitizer, ImageUpload, JsonSchema, ApiResponse |
| `src/Controllers/` | kontroleri web dijela; `Api/` su kontroleri REST API-ja |
| `src/Models/` | rad s bazom; jedna klasa po tablici ili skupini tablica (Quiz, Question, Attempt, User...) |
| `src/Services/` | logika koja nije vezana uz jednu tablicu: `Notifier` (obavijesti), `OpenTriviaClient` (vanjski servis), `QuestionInput` (provjera pitanja) |
| `views/` | HTML predlošci; `layout.php` je okvir svake stranice, `partials/` su dijelovi koji se ponavljaju |
| `config/config.php` | postavke, čitaju se iz `.env` |
| `database/quiz_app.sql` | cijela baza: struktura (18 tablica) i testni podaci |
| `docs/` | dokumentacija, OpenAPI specifikacija, JSON Scheme |
| `tests/run.php` | automatski testovi |
| `bin/` | pomoćne skripte za naredbeni redak |
| `storage/` | `logs/app.log` (greške), `cache/` (spremljeni odgovori vanjskog servisa) |

## 3. Put zahtjeva: od preglednika do kontrolera

### 3.1 `.htaccess`: samo `public/` je javan

Korijenski `.htaccess` sve zahtjeve preusmjerava u `public/` i zabranjuje datoteke koje počinju točkom (npr. `.env`).
Tako se izvorni kod, baza i tajne ne mogu preuzeti preko preglednika.

`public/.htaccess` radi dvije stvari:

```apache
# 1) Apache ponekad ne prosljeđuje zaglavlje Authorization, a ono treba API tokenima
RewriteCond %{HTTP:Authorization} .
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]

# 2) postojeće datoteke (CSS, JS, slike) poslužuju se izravno, sve ostalo ide u index.php
RewriteCond %{REQUEST_FILENAME} -f [OR]
RewriteCond %{REQUEST_FILENAME} -d
RewriteRule ^ - [L]
RewriteRule ^ index.php [L]
```

### 3.2 `public/index.php`: ulazna točka

Učita `src/bootstrap.php`, a zatim **registrira sve rute** jednu ispod druge i na kraju pozove `dispatch`:

```php
$router->get('/kvizovi/{id}',          [QuizController::class, 'show']);
$router->post('/kvizovi/{id}/rjesavaj', [AttemptController::class, 'start']);
...
$router->dispatch($_SERVER['REQUEST_METHOD'], $_SERVER['REQUEST_URI']);
```

Prednost: sve adrese aplikacije su na jednom mjestu, pa je lako vidjeti što aplikacija nudi.

### 3.3 `src/bootstrap.php`: priprema

1. **Autoloader** (PSR-4): kad kod prvi put spomene klasu `App\Core\Router`, PHP automatski učita `src/Core/Router.php`. Zato nigdje nema ručnih `require` za klase.
2. Učita `helpers.php` i postavke iz **`.env`** (`Env::load`). Lozinka baze i ostale postavke nikad nisu u kodu.
3. **Sesija** sa sigurnim postavkama: kolačić `HttpOnly` (JavaScript ga ne može pročitati), `SameSite=Lax`, `Secure` na HTTPS-u, `use_strict_mode`. Za `/api/v1/` sesija se ne pokreće jer API koristi tokene.
4. **Obrada grešaka** (`set_exception_handler`): svaka neuhvaćena greška zapisuje se u `storage/logs/app.log`, a korisnik vidi samo općenitu stranicu 500. API u tom slučaju vraća JSON grešku. Detalji (SQL, putanje) prikazuju se samo ako je `APP_DEBUG=true`.

## 4. Router i CSRF zaštita

`src/Core/Router.php` pretvara putanju s parametrom u regularni izraz:

```php
// "/kvizovi/{id}"  ->  #^/kvizovi/(?P<id>[^/]+)$#
$regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $path) . '$#';
```

`dispatch` redom provjerava rute:

- ako putanja ne postoji → **404**; ako postoji, ali s drugom metodom (npr. GET umjesto POST) → **405**,
- za **svaki POST izvan API-ja automatski poziva `Csrf::verify()`**, pa nijedan kontroler ne može „zaboraviti” CSRF provjeru,
- imenovane grupe iz regexa (`id`, `qid`) šalju se kao argumenti metodi kontrolera: `show(string $id)`.

**CSRF** (`src/Core/Csrf.php`): u sesiji se čuva nasumičan token (`random_bytes(32)`), a svaki obrazac ga šalje kao skriveno polje
(`csrf_field()`). Usporedba je `hash_equals` (otporna na mjerenje vremena), a prazan token se nikad ne prihvaća.
Druga stranica ne zna token, pa ne može natjerati preglednik prijavljenog korisnika da pošalje obrazac u njegovo ime.

## 5. Kontroleri i provjera ovlasti

Svi web kontroleri nasljeđuju `src/Core/Controller.php`, koji daje zajedničke pomoćne metode:

| Metoda | Što radi |
|---|---|
| `notFound()`, `forbidden()` | prikaže 404 ili 403 i prekine izvršavanje |
| `id($raw)` | parametar iz adrese mora biti pozitivan cijeli broj, inače 404 |
| `canManage($quiz)` | admin ili autor kviza |
| `manageableQuiz($id)` | kreator/admin + kviz postoji (404) + smije ga mijenjati (403); koristi se u cijelom CMS-u |
| `back($type, $poruka, $putanja)` | flash poruka + preusmjerenje |
| `isFetch()` | je li zahtjev poslao JavaScript (fetch); tada uklanjanje obavijesti vraća samo status 204 umjesto preusmjerenja |

**Prijava i uloge** su u `src/Core/Auth.php`:

- `Auth::user()` **pri svakom zahtjevu ponovno čita korisnika iz baze**. Zato deaktivacija računa ili promjena uloge vrijedi odmah, i za već otvorene sesije.
- `Auth::requireLogin()` neprijavljenog korisnika šalje na `/prijava`; `Auth::requireRole('creator', 'admin')` uz to provjerava ulogu i vraća **403**.
- `Auth::attempt()` provjerava lozinku s `password_verify`. Ako e-mail ne postoji, svejedno provjerava jedan unaprijed izračunati hash (`DUMMY_HASH`), pa prijava traje jednako dugo i ne otkriva koji e-mailovi postoje.
- `Auth::login()` poziva `session_regenerate_id(true)` (zaštita od *session fixation* napada) i briše stari CSRF token.

Važno pravilo projekta: **skriveni gumb nije zaštita.** Svaka radnja provjerava ovlast na poslužitelju, čak i kad je gumb u sučelju skriven.

## 6. Prikaz: predlošci, layout, poruke

`View::render('quizzes/show', [...])` (`src/Core/View.php`):

1. pretvori niz podataka u varijable (`extract`),
2. izvede `views/quizzes/show.php` i rezultat spremi u `$content` (output buffering),
3. izvede `views/layout.php`, koji oko `$content` iscrta zaglavlje, navigaciju, zvonce, flash poruke i podnožje.

`View::partial('quiz_card', [...])` ubaci mali dio iz `views/partials/` (kartica kviza, straničenje, rang lista, blok pitanja...).

**Svaki ispis podataka ide kroz `e()`** (`htmlspecialchars`), pa tekst koji je upisao korisnik ne može postati HTML ili skripta (zaštita od XSS-a).
Iznimka je sadržaj iz uređivača Quill, koji se ispisuje kao HTML, ali je prije spremanja očišćen (`HtmlSanitizer`, poglavlje 8).

**Flash poruke** (`src/Core/Flash.php`): poruka „Kviz je spremljen” sprema se u sesiju prije preusmjerenja, a layout je prikaže
jednom i obriše. To je obrazac **POST → preusmjerenje → GET**: osvježavanje stranice nakon spremanja ne šalje obrazac ponovno.

## 7. Baza podataka i modeli

### 7.1 Veza

`Database::pdo()` (`src/Core/Database.php`) stvara **jednu PDO vezu po zahtjevu** s postavkama:

- `ERRMODE_EXCEPTION`: svaka SQL greška je iznimka (ne prolazi tiho),
- `FETCH_ASSOC`: redovi su asocijativni nizovi,
- `EMULATE_PREPARES = false`: pravi pripremljeni upiti u bazi,
- `charset=utf8mb4`: ispravna hrvatska slova i emoji.

### 7.2 Pripremljeni upiti

Svi upiti koriste parametre, nikad lijepljenje korisničkog unosa u SQL:

```php
$stmt = Database::pdo()->prepare('SELECT * FROM quiz_attempts WHERE quiz_id = :q AND user_id = :u');
$stmt->execute(['q' => $quizId, 'u' => $userId]);
```

Kod sortiranja se u SQL umeće samo vrijednost s **unaprijed zadanog popisa** (`Quiz::SORTS`), nikad ono što je stiglo u adresi.

**Pretraga** (kvizovi, CMS, novosti): funkcija `like_patterns()` u `helpers.php` rastavi upit na najviše 5 riječi i od svake napravi uzorak `%riječ%` (znakovi `%` i `_` se escapeaju pa se traže doslovno). Za svaku riječ model doda jedan uvjet, npr. `CONCAT_WS(' ', q.title, q.summary, q.keywords, q.content, c.name) LIKE :w0`: stupci se spoje u jedan tekst i riječ se mora pojaviti bilo gdje u njemu. Sve riječi moraju biti pronađene (uvjeti su spojeni s `AND`).
Filtar „Prijatelji prvo” ispred odabranog sortiranja doda `(q.author_id IN (...)) DESC`; ID-jevi prijatelja dolaze iz baze (`Friendship::friendIds`) i pretvaraju se u cijele brojeve. Javni API ne zna tko je prijavljen, pa kad je kvačica uključena, `quiz-list.js` umjesto API-ja učita stranicu s poslužitelja.
Pretraga (`Quiz::publishedWhere`) dijeli upit na riječi (najviše 5); svaka riječ mora se pojaviti u naslovu, sažetku,
ključnim riječima, sadržaju ili nazivu kategorije, a znakovi `%` i `_` se escapiraju da ne djeluju kao zamjenski znakovi.

### 7.3 Modeli

Modeli su klase sa statičnim metodama, po jedna za dio baze:

| Model | Odgovornost |
|---|---|
| `User`, `ApiToken`, `CreatorRequest` | korisnici, tokeni za API, zahtjevi za ulogu kreatora |
| `Category`, `Quiz`, `Question` | kategorije, kvizovi (javni popis, pretraga, kviz dana, CMS), pitanja i odgovori |
| `Attempt`, `Rating` | pokušaji rješavanja, bodovanje, rang lista; ocjene |
| `Friendship`, `Challenge`, `Notification` | prijatelji, izazovi, osobne obavijesti |
| `Announcement`, `DailyQuiz`, `Stats` | novosti, kviz dana i prijedlozi, statistika za administraciju |

### 7.4 Transakcije

Kad se više zapisa mora spremiti „sve ili ništa”, koristi se transakcija:

- `Question::create`: pitanje i njegovi odgovori,
- spremanje **novog kviza s pitanjima**: kviz i sva pitanja (`Question::create` se tada priključi vanjskoj transakciji, provjerom `inTransaction()`),
- `Question::createMany`: uvoz iz Open Trivia DB,
- `Attempt::finish`: rezultat i svi odgovori; uz to `SELECT ... FOR UPDATE` zaključava pokušaj, pa dvostruki klik na „Predaj” ne upiše rezultat dvaput,
- odluka o zahtjevu za kreatora i prihvaćanje prijedloga za kviz dana.

### 7.5 Pravila u samoj bazi

Strani ključevi čuvaju dosljednost i kad kod pogriješi: brisanje kviza **kaskadno** briše pitanja, pokušaje i ocjene;
kategorija s kvizovima se **ne može obrisati** (`RESTRICT`); novost ostaje kad se obriše njezin kviz (`SET NULL`).
E-mail i korisničko ime su `UNIQUE`, a ocjena je jedinstvena po paru (kviz, korisnik).

**Promjena strukture postojeće baze** radi se naredbom `ALTER TABLE`, a ne ponovnim uvozom, da se ne izgube podaci. Primjer je stupac `quizzes.single_attempt` (kviz s jednim pokušajem): u bazu je dodan s `ALTER TABLE quizzes ADD COLUMN single_attempt TINYINT(1) NOT NULL DEFAULT 0`, a isti stupac je upisan i u `database/quiz_app.sql` za nove instalacije. Zadana vrijednost 0 znači da se postojeći kvizovi ponašaju kao i prije.

## 8. Provjera unosa i čišćenje podataka

| Klasa | Za što |
|---|---|
| `Validator` (`src/Core`) | lančana provjera polja obrasca: `required`, `length`, `email`, `regex`, `password`, `same`; za svako polje pamti prvu grešku |
| `QuestionInput` (`src/Services`) | pravila za pitanje (vrsta, tekst, 2-6 odgovora, broj točnih, prihvatljivi odgovori). Koriste ga i obrazac „Novo pitanje” i blok pitanja na obrascu „Novi kviz”, pa su pravila na jednom mjestu |
| `JsonSchema` (`src/Core`) | vlastita provjera JSON-a prema shemi (podskup JSON Schema 2020-12); koristi ga API i skripta `bin/validate-schema.php` |
| `HtmlSanitizer` (`src/Core`) | čisti HTML iz uređivača: dopušten je samo popis bezopasnih oznaka (`p`, `strong`, `ul`...), svi atributi se brišu osim sigurnog `href` (samo `http(s)` i `mailto`), a `script`, `iframe`, `style` i slično nestaju zajedno sa sadržajem |
| `ImageUpload` (`src/Core`) | slika kviza: najviše 2 MB, **stvarni** tip datoteke provjerava `finfo` (ne ono što tvrdi preglednik), dodatno `getimagesize`, a ime je nasumično (`random_bytes`) pa se ne može pogoditi ni prepisati |

Kad provjera ne prođe, kontroler vraća **HTTP 422** i isti obrazac s porukom uz svako neispravno polje i s već upisanim podacima.

## 9. Primjer od početka do kraja: novi kviz s pitanjima

Kreator klikne **Moji kvizovi → Novi kviz**, upiše podatke i dva pitanja te klikne „Stvori kviz”.

1. **GET `/upravljanje/kvizovi/novi`** → `QuizManageController::create()` provjeri ulogu (`requireRole('creator', 'admin')`) i iscrta `views/manage/quiz_form.php`. Obrazac ima jedan prazan blok pitanja (`views/partials/new_question.php`) i predložak (`<template>`) za nove blokove.
2. **JavaScript** `public/assets/js/new-questions.js`: „+ Dodaj još jedno pitanje” klonira predložak i u imenima polja zamijeni `__i__` novim brojem (`questions[1][question_text]`...). Promjena vrste pitanja skriva ili prikazuje ponuđene odnosno prihvatljive odgovore.
3. **POST `/upravljanje/kvizovi`** → Router provjeri **CSRF token** → `QuizManageController::store()`:
   - `validate()` provjeri naslov, sažetak, kategoriju, vremensko ograničenje i datume, pročita neobaveznu kvačicu „samo jedan pokušaj” (`single_attempt`), a sadržaj očisti `HtmlSanitizer`-om,
   - `newQuestions()` prođe kroz `$_POST['questions']`, preskoči potpuno prazne blokove, a ostale provjeri s `QuestionInput::parse()`,
   - ako išta nije ispravno → **422** i isti obrazac s porukama; ništa se ne sprema,
   - inače se spremi slika (`ImageUpload`), pa se **u jednoj transakciji** spreme kviz (`Quiz::create`, uvijek kao nacrt) i sva pitanja (`Question::create`). Ako bilo što pukne, transakcija se poništi, a slika obriše.
4. **Preusmjerenje** na `/upravljanje/kvizovi/{id}/uredi` s porukom „Kviz je spremljen kao nacrt s 2 pitanja...”.
5. Kreator klikne **„Objavi”** → `publish()` provjeri da kviz ima barem jedno pitanje i da su sva odobrena, postavi status `published` i, ako je to prva objava, `Notifier::quizPublished` pošalje obavijest autorovim prijateljima.

## 10. Rješavanje kviza i bodovanje

Kontroler je `AttemptController`, a logika je u modelu `Attempt`.

- **Početak** (`start`): korisnik mora biti prijavljen, a `unavailableReason()` provjerava je li kviz objavljen, u razdoblju dostupnosti i ima li odobrenih pitanja. Ako postoji nedovršen pokušaj koji još nije istekao, korisnik ga nastavlja; inače se stvara novi (`started_at = NOW()`).
- **Samo jedan pokušaj** (stupac `quizzes.single_attempt`, kvačica na obrascu kviza): ako korisnik već ima završen pokušaj, `start` ga preusmjeri na rezultat umjesto da otvori novi. Nedovršen pokušaj kojem je isteklo vrijeme zaključa se s 0 bodova i također se računa. Stranica kviza tada umjesto gumba „Riješi kviz” prikazuje poveznicu na rezultat, a `ChallengeController` ne dopušta izazvati prijatelja koji je kviz već riješio.
- **Prikaz** (`show`): iz pitanja se **uklanjaju oznake točnih odgovora** prije nego što se pošalju pregledniku.
- **Vrijeme mjeri baza** (`TIMESTAMPDIFF`), ne preglednik. Odbrojavanje u `quiz-timer.js` je samo prikaz i automatska predaja. Uz ograničenje se dopušta 10 s tolerancije (`GRACE_SECONDS`) zbog mreže; kasnija predaja se boduje s 0.
- **Bodovanje** (`Attempt::grade`), 1 bod po pitanju:

```php
case 'single_choice':   // odabrani ID mora postojati u OVOM pitanju i biti točan
case 'multiple_choice': // skup odabranih ID-jeva mora biti JEDNAK skupu točnih
case 'fill_in':         // usporedba bez razlike velikih/malih slova i suvišnih razmaka
```

  ID odgovora iz nekog drugog pitanja se ne priznaje, pa se bodovi ne mogu „podmetnuti” izmjenom HTML-a.
- **Spremanje** (`Attempt::finish`) je jedna transakcija sa zaključavanjem retka (vidi 7.4). Svaki odgovor se sprema kao JSON (`{"ids":[3]}` ili `{"text":"Sunce"}`) s oznakom točnosti, za pregled odgovora.
- **Rang lista** (`Attempt::leaderboard`): najbolji pokušaj svakog korisnika, poredano po točnosti pa po vremenu, prvih 10.
- **Rezultat** vidi samo vlasnik pokušaja i administrator; ostali dobivaju 403.

## 11. Društveni dio: prijatelji, izazovi, obavijesti

- **Prijateljstvo** (`Friendship`) je jedan redak po paru korisnika sa stanjem `pending` ili `accepted`. Ako A pošalje zahtjev B-u, a B je već poslao zahtjev A-u, kod ih odmah spoji (automatsko prihvaćanje).
- **Izazov** (`Challenge`): izazivač mora biti riješio kviz i izazvati prijatelja. Kad izazvani preda pokušaj, `AttemptController` pozove završavanje njegovih izazova za taj kviz; pobjednik je onaj s većom točnošću, a kod jednake točnosti onaj s kraćim vremenom.
- **Obavijesti** šalje **samo `src/Services/Notifier.php`**: jedna metoda za svaki događaj (zahtjev za prijateljstvo, novi izazov, odobren kreator, prijedlog za kviz dana...). Kontroleri ne pišu u tablicu `notifications` izravno, pa je na jednom mjestu vidljivo tko kada dobiva obavijest.
- **Kviz samo za prijatelje** (stupac `quizzes.friends_only`, kvačica na obrascu kviza): pravilo je na jednom mjestu u modelu `Quiz`. `visibleSql()` dodaje uvjet u upite popisa (posjetitelj vidi samo javne kvizove, administrator sve, a prijavljeni korisnik i kvizove svojih prijatelja i svoje), a `canView()` istu provjeru radi za jedan kviz u kontrolerima (detalj, rješavanje, ocjena, izazov, API). Tko ne smije vidjeti kviz dobiva 404, pa se ne otkriva ni da kviz postoji. Takav kviz ne može biti kviz dana i ne stvara novost. Javni API nema sesiju, pa kad prijavljeni korisnik vidi i takve kvizove, pretragu u popisu radi poslužitelj (`data-server` u `quiz-list.js`).
- **Zvonce** u zaglavlju (`views/partials/notification_panel.php` i `app.js`) ima kartice „Za mene” (osobne obavijesti) i „Novosti” (javne novosti koje korisnik još nije vidio, tablica `announcement_reads`).

## 12. Kviz dana

`Quiz::dailyFor($datum)`:

1. ako je administrator za taj dan postavio kviz (tablica `daily_quizzes`) i taj je kviz još objavljen i dostupan, vrati njega,
2. inače izračuna redni broj dana od 1. 1. 1970. i uzme kviz na mjestu `broj_dana % broj_dostupnih_kvizova` (poredano po ID-u).

Tako se kviz dana mijenja u ponoć i redom prolazi kroz sve kvizove, bez cron poslova i bez spremanja izbora. Kreatori kviz samo
**predlažu** (`daily_proposals`), a administrator prijedlog prihvaća ili odbija (`DailyQuizController`).

## 13. Vlastiti REST API

Kontroleri su u `src/Controllers/Api/`, a sve rute počinju s `/api/v1/` (7 krajnjih točaka, popis u [API.md](API.md)).

- **`ApiController`** (bazna klasa): čita token iz zaglavlja `Authorization: Bearer ...`, provjerava ulogu (401/403), čita JSON tijelo (samo `application/json`, najviše 1 MB) i provjerava ga JSON Schemom iz `docs/schemas/`.
- **Tokeni** (`ApiToken`): `qh_` + 48 nasumičnih heksadekadskih znakova. Korisnik ga vidi jednom, a u bazi je samo **SHA-256 hash**, pa krađa baze ne otkriva tokene. Deaktiviran račun odmah gubi pristup.
- **`ApiResponse`**: svaki odgovor ima isti oblik (`data` + `meta` ili `error`), a format je JSON ili XML (`?format=xml` ili zaglavlje `Accept`). XML se izrađuje s `XMLWriter`.
- **`QuizApiController`**: javno vraća samo objavljene kvizove; nikad ne šalje točne odgovore; neobjavljeni kviz vraća 404 da se ne otkrije da postoji; POST uvijek stvara nacrt; PATCH mijenja samo poslana polja. Detalj kviza sadrži i `single_attempt`; ta se postavka mijenja samo u CMS-u, pa je PATCH zadržava.
- **`DocsApiController`**: poslužuje `docs/openapi.json` (u nju umeće adresu poslužitelja i iste JSON Scheme koje koristi validacija) i stranicu sa Swagger UI na `/api/docs`.
- API **ne koristi sesiju ni kolačiće**, pa mu ne treba CSRF provjera.
- I sama aplikacija koristi API: popis kvizova (`quiz-list.js`) učitava se preko `GET /api/v1/kvizovi`.

## 14. Vanjski servis Open Trivia DB

`src/Services/OpenTriviaClient.php` (detaljno u [VANJSKI-SERVIS.md](VANJSKI-SERVIS.md)):

- cURL zahtjev s **vremenskim ograničenjem** (8 s), samo preko HTTPS-a, bez praćenja preusmjerenja,
- **predmemorija** popisa kategorija na 24 h u `storage/cache/` (uz prikaz vremena zadnjeg dohvata); ako servis ne radi, koristi se zadnja spremljena verzija,
- poštuje ograničenje servisa (jedan zahtjev u 5 s) i ne šalje prebrz zahtjev,
- **provjerava odgovor**: neočekivana struktura, nedostajuća polja ili `response_code` različit od 0 postaju razumljiva poruka (`ExternalServiceException`), a ne pad aplikacije,
- **testni način** (`TRIVIA_MOCK=timeout|error|invalid`) za demonstraciju kvara.

`TriviaImportController` uvezena pitanja sprema kao **neodobrena**, jer su na engleskom i treba ih pregledati.

## 15. JavaScript

Sav JavaScript je u `public/assets/js/`, bez biblioteka (osim uređivača Quill). Pravilo: **stranica mora raditi i bez JavaScripta.**

| Datoteka | Što radi | Bez JavaScripta |
|---|---|---|
| `app.js` | potvrda opasnih radnji (`data-confirm`), zvonce i kartice, uklanjanje obavijesti bez osvježavanja, brojač na gumbu „Odobri odabrana (n)”, tamna tema, zatvaranje padajućih izbornika | obični obrasci; poslužitelj vraća na isto mjesto |
| `quiz-list.js` | popis kvizova preko vlastitog API-ja, pretraga, filtri i straničenje bez osvježavanja (adresa u pregledniku prati filtre); kad popis ovisi o prijavljenom korisniku („Prijatelji prvo” ili kvizovi samo za prijatelje), učita stranicu s poslužitelja jer API ne zna tko je prijavljen | popis iscrtava poslužitelj |
| `quiz-timer.js` | odbrojavanje i automatska predaja kviza | vrijeme svejedno mjeri poslužitelj |
| `question-form.js` | prikaz polja prema vrsti pitanja | vidljiva su sva polja |
| `new-questions.js` | dodavanje i uklanjanje pitanja na obrascu „Novi kviz” | jedno pitanje, ostala nakon spremanja |
| `editor.js` | uređivač Quill za opis kviza i novosti | obično tekstualno polje |

Kad JavaScript uklanja obavijest preko `fetch`, dodaje zaglavlje `X-Requested-With: fetch`, po kojem kontroler (`isFetch()`) zna da treba vratiti samo status 204 umjesto preusmjerenja. Ako `fetch` ne uspije, obrazac se pošalje na običan način.

Odobravanje pitanja namjerno je obično slanje obrasca: poslužitelj spremi promjenu i vrati korisnika na isto pitanje (sidro `#pitanje-N`). JavaScript samo broji označene kvačice na gumbu „Odobri odabrana (n)”. Kvačice su izvan obrasca, ali mu pripadaju preko HTML atributa `form="bulk-approve"`.

## 16. CSS i tamna tema

`public/assets/css/style.css` je čisti CSS bez frameworka. Boje su **CSS varijable** (`--bg`, `--text`, `--primary`...):

- tamna tema prati postavku sustava (`prefers-color-scheme: dark`),
- gumb 🌙/☀️ postavlja `data-theme` na `<html>` i pamti izbor u `localStorage`,
- mali skript u `<head>` layouta primijeni spremljeni izbor **prije** iscrtavanja, pa stranica ne bljesne svijetlo.

Prikaz se prilagođava širini ekrana (`<meta name="viewport">` u `layout.php` i `@media` pravila u CSS-u), pa radi i na mobitelu: na uskom ekranu obrasci idu u jedan stupac, prozorčić zvonca zauzme širinu ekrana, a kartica kviza dana postaje okomita.

## 17. Testovi i pomoćne skripte

- **`php tests/run.php`**: 40 automatskih provjera bez baze (bodovanje sve tri vrste pitanja i pokušaj podmetanja tuđeg ID-a, JSON Schema, XML izlaz, sanitizacija HTML-a, provjera unosa pitanja, je li svaka API ruta dokumentirana u OpenAPI-ju). Vlastiti mali `check()`, bez PHPUnita.
- **`php bin/validate-schema.php shema.json podaci.json`**: ručna provjera JSON-a prema shemi (ista klasa kao u API-ju).
- **`php bin/docs-html.php`**: izrađuje HTML verzije ovog dokumenta i dijagrama za čitanje u pregledniku.
- Ručni scenariji (100) s očekivanim i dobivenim rezultatom: [TESTOVI.md](TESTOVI.md).

## 18. Sigurnost: gdje je što u kodu

| Prijetnja | Zaštita | Gdje |
|---|---|---|
| SQL injection | pripremljeni upiti, ORDER BY samo s popisa | svi modeli, `Quiz::SORTS` |
| XSS | `e()` na svakom ispisu, čišćenje HTML-a iz uređivača | `helpers.php`, `HtmlSanitizer` |
| CSRF | token na svakom POST obrascu, automatska provjera | `Csrf`, `Router::dispatch` |
| krađa lozinki | `password_hash` / `password_verify`, automatski rehash | `User`, `Auth` |
| otkrivanje računa | jednako vrijeme prijave (DUMMY_HASH), ista poruka | `Auth::attempt` |
| session fixation | novi ID sesije pri prijavi i promjeni lozinke | `Auth::login`, `ProfileController` |
| neovlašten pristup | uloga i vlasništvo na poslužitelju | `Auth::requireRole`, `Controller::manageableQuiz` |
| zlonamjerna datoteka | stvarni MIME tip, veličina, nasumično ime, PHP se ne izvršava u uploads/ | `ImageUpload`, `.htaccess` |
| curenje tajni | `.env` izvan gita i izvan weba | `.gitignore`, korijenski `.htaccess` |
| curenje detalja greške | općenita poruka, detalji u logu | `bootstrap.php` |
| clickjacking, pogađanje vrste sadržaja | zaglavlja `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`; PHP ne otkriva verziju (`X-Powered-By` uklonjen) | `bootstrap.php` |
| tuđi privatni kviz | kviz „samo za prijatelje” ostalima vraća 404 | `Quiz::visibleSql`, `Quiz::canView` |
| API tokeni | samo hash u bazi, provjera aktivnosti računa | `ApiToken` |
| XML napadi | XML se samo izrađuje (XMLWriter), nikad ne parsira | `ApiResponse` |
| dvostruka predaja | transakcija + `FOR UPDATE` | `Attempt::finish` |

## 19. Kako dodati novu funkciju

Recept koji prati cijeli projekt, na primjeru „stranica s mojim ocjenama”:

1. **Ruta** u `public/index.php`: `$router->get('/moje-ocjene', [RatingController::class, 'mine']);`
2. **Model**: metoda u `src/Models/Rating.php` s pripremljenim upitom, npr. `forUser(int $userId): array`.
3. **Kontroler**: metoda `mine()` koja prvo provjeri ovlast (`Auth::requireLogin()`), dohvati podatke iz modela i pozove `View::render('ratings/mine', [...])`.
4. **Predložak** `views/ratings/mine.php`: HTML, svaki podatak kroz `e()`.
5. Za **POST** radnju: obrazac s `csrf_field()`, provjera unosa (422 s porukama), spremanje, pa `back('success', ...)` (POST → preusmjerenje → GET).
6. Po potrebi: poveznica u `views/layout.php`, scenarij u `docs/TESTOVI.md`, a za API i zapis u `docs/openapi.json` (test to provjerava).

## 20. Pojmovnik

| Pojam | Značenje |
|---|---|
| Front controller | jedna datoteka (`public/index.php`) kroz koju prolaze svi zahtjevi |
| Router | dio koji prema adresi i metodi odluči koja metoda kontrolera se poziva |
| MVC | podjela na modele (podaci), predloške (prikaz) i kontrolere (logika zahtjeva) |
| PSR-4 autoloader | automatsko učitavanje klase prema imenu: `App\Core\Auth` → `src/Core/Auth.php` |
| PDO, pripremljeni upit | PHP-ov sloj za bazu; upit i podaci šalju se odvojeno, pa unos ne može promijeniti SQL |
| Transakcija | skup upita koji se spremi u cijelosti ili se poništi u cijelosti |
| Sesija | podaci o korisniku na poslužitelju, povezani s preglednikom preko kolačića |
| CSRF | napad u kojem tuđa stranica šalje obrazac u ime prijavljenog korisnika |
| XSS | napad u kojem se u stranicu ubaci skripta preko korisničkog unosa |
| Flash poruka | poruka koja se prikaže jednom, nakon preusmjerenja |
| Bearer token | tajni niz u zaglavlju zahtjeva kojim se API klijent predstavlja |
| JSON Schema | opis kako JSON podaci moraju izgledati, koristi se za provjeru |
| curl | alat za slanje HTTP zahtjeva iz terminala (npr. `curl.exe -i "http://localhost/QuizHub/public/api/v1/kvizovi"`); u PowerShellu se piše `curl.exe` |
| OpenAPI, Swagger UI | OpenAPI je standardni opis REST API-ja (`docs/openapi.json`), a Swagger UI je interaktivna dokumentacija napravljena iz te specifikacije, u kojoj se API može isprobati iz preglednika (`/api/docs`) |
| Progresivno poboljšanje | stranica radi bez JavaScripta, a JavaScript je samo čini bržom i ugodnijom |
