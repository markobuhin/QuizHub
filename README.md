# QuizHub: platforma za izradu i rješavanje kvizova

Web aplikacija u PHP-u i MySQL-u. Semestralni projekt iz kolegija **Napredno web programiranje servisa**.

Kreatori objavljuju kvizove, a registrirani korisnici ih rješavaju (po potrebi uz vremensko ograničenje)
i natječu se na rang listama. Ulogu kreatora korisnik dobiva tek kad je administrator odobri.
U projektu „vijesti” iz uputa odgovaraju **kvizovima** (naslov, sažetak, sadržaj, kategorija, autor, slika, datum objave),
a postoji i zaseban modul **obavijesti**.

## Zahtjevi

- PHP **8.1+** s ekstenzijama `pdo_mysql`, `mbstring`, `fileinfo`, `curl`, `openssl`, `xmlwriter`, `dom` (u XAMPP-u su uključene)
- MySQL 8 ili MariaDB 10.4+ (potrebne su window funkcije za rang listu)
- Apache s `mod_rewrite` i `AllowOverride All` (zadano u XAMPP-u)
- Pristup internetu za vanjski servis Open Trivia DB (ostatak aplikacije radi i bez njega)
- Nema Composer ovisnosti. Uređivač obogaćenog teksta [Quill 1.3.7](https://quilljs.com) učitava se s CDN-a (jsDelivr).
  Ako se ne učita, ostaje obično tekstualno polje.

## Pokretanje (XAMPP, Windows)

> Detaljne upute za drugo računalo, s rješenjima čestih problema, nalaze se u [POKRETANJE.md](POKRETANJE.md).

1. Kopirajte projekt u `C:\xampp\htdocs\QuizHub`.
2. U XAMPP Control Panelu pokrenite **Apache** i **MySQL**.
   > Ako Apache ne može pokrenuti port 80, port vjerojatno zauzima IIS. Zaustavite ga naredbom
   > `net stop w3svc` (PowerShell kao administrator) ili u `httpd.conf` promijenite `Listen 80` u `Listen 8080`.
3. Uvezite bazu: u phpMyAdminu (`http://localhost/phpmyadmin`) → *Import* → `database/quiz_app.sql`.
   Jedna datoteka sadrži strukturu (17 tablica s vezama) i testne podatke. Možete i iz naredbenog retka:
   ```bash
   C:\xampp\mysql\bin\mysql -u root < database/quiz_app.sql
   ```
4. Kopirajte `.env.example` u `.env`. Zadane vrijednosti odgovaraju XAMPP-u (korisnik `root`, prazna lozinka).
5. Otvorite `http://localhost/QuizHub/` (automatski preusmjerava na `public/`).

Bez Apachea (samo za razvoj) možete koristiti PHP-ov ugrađeni poslužitelj: `php -S localhost:8000 -t public public/index.php`.

## Testni računi

Pristupni podaci predaju se kroz LMS. Svi testni računi u `quiz_app.sql` imaju lozinku `Test1234!`
(to su izmišljeni lokalni podaci, nisu produkcijski).

| E-mail | Uloga |
|---|---|
| admin@kviz.test | Administrator |
| kreator@kviz.test | Kreator |
| korisnik@kviz.test | Registrirani korisnik |
| korisnik2@kviz.test | Registrirani korisnik (ima zahtjev za ulogu kreatora na čekanju) |
| neaktivan@kviz.test | Deaktiviran račun (prijava se odbija) |
| ana@, luka@kviz.test | Kreatori (dodatni računi za prijateljstva) |
| ivan@, petra@, maja@, tomislav@, ema@, filip@kviz.test | Registrirani korisnici (dodatni računi za prijateljstva) |

Za isprobavanje prijatelja najbolje je prijaviti se kao **korisnik@kviz.test**. Taj račun ima 4 prijatelja
(kreator, ana, ivan, petra), 4 primljena zahtjeva (korisnik2, luka, maja, tomislav) i 2 poslana zahtjeva (ema, filip).
Primljene zahtjeve možete prihvatiti ili odbiti, poslane povući, a prijatelje ukloniti. Prijavom kao **ema** ili **filip**
vidi se druga strana: zahtjev od korisnika čeka njihov odgovor.

## Korisničke uloge

| Uloga | Ovlasti |
|---|---|
| Posjetitelj | pregled objavljenih kvizova, obavijesti i rang lista; pretraga, filtriranje, straničenje |
| Registrirani korisnik | + rješavanje kvizova, prijatelji, profil, promjena lozinke, zahtjev za ulogu kreatora |
| Kreator (urednik) | + CMS za **vlastite** kvizove i pitanja, uvoz pitanja iz Open Trivia DB, prijedlog za kviz dana, API tokeni |
| Administrator | + svi kvizovi, kategorije, obavijesti, korisnici (uloge, aktivacija/deaktivacija), odobravanje kreatora, raspored kviza dana, statistika |

Ovlasti se provjeravaju na poslužitelju za svaku radnju i za svaki zapis. Kreator koji pokuša urediti tuđi kviz dobiva 403.

## Funkcionalnosti

**Javni dio:**
- početna stranica s opisom, kvizom dana, najnovijim kvizovima i obavijestima
- popis kvizova s pretragom, filtriranjem po kategoriji i straničenjem (preko vlastitog API-ja)
- detalj kviza i rang lista
- obavijesti s pretragom, filtriranjem po kategoriji i straničenjem
- stranica „O projektu”
- registracija, prijava i profil (podaci, lozinka)

**Ocjene i kviz dana:**
- ocjena 1–5 i komentar nakon rješavanja (jedna po korisniku, može se mijenjati); admin briše neprimjerene komentare
- popis kvizova poredan po najnovijima, najbolje ocijenjenima ili najpopularnijima (i u API-ju: `?sort=`)
- filtar **„Prijatelji prvo”** (za prijavljene): kvizovi prijatelja na vrhu popisa s oznakom „Od prijatelja”, a zatim ostali, po odabranom redoslijedu
- neobavezna postavka kviza **„Kviz se može riješiti samo jednom”**: korisnik tada ima jedan pokušaj, a poslije vidi samo svoj rezultat
- neobavezna postavka kviza **„Kviz vide samo moji prijatelji”** (npr. kviz za razred): kviz tada vide i rješavaju samo autor, njegovi prijatelji i administrator; za sve ostale (i u API-ju) kviz ne postoji (404), a ne može biti ni kviz dana
- kviz dana: određuje ga **administrator** (Administracija → Kviz dana, raspored za sljedećih 14 dana i kasnije datume). Kreator kviz može samo **predložiti** (uz napomenu), a administrator prijedlog odobri za datum ili odbije; kreator dobiva obavijest. Za dane bez odabranog kviza svaki dan u ponoć automatski se bira drugi objavljeni kviz
- tamni način rada (gumb u zaglavlju; bez izbora vrijedi postavka operativnog sustava)

**Prijatelji i osobne obavijesti** (prijavljeni korisnici):
- slanje zahtjeva po korisničkom imenu ili gumbom „Dodaj za prijatelja” uz autora kviza; prihvaćanje, odbijanje, uklanjanje
- „Moje obavijesti” s brojem nepročitanih u izborniku. Obavijest stiže kad:
  - netko pošalje ili prihvati zahtjev za prijateljstvo
  - administrator odobri ili odbije zahtjev za kreatora (korisniku), a kod odobrenja i svim njegovim prijateljima („prijatelj je postao kreator”)
  - prijatelj prvi put objavi kviz (na webu ili preko API-ja); ponovna objava nakon povlačenja ne šalje novu obavijest
- javne „Novosti” (vijesti koje piše administrator, u izborniku „Novosti”) odvojene su od osobnih: osobne vidi samo njihov primatelj

**Rješavanje kvizova:**
- tri vrste pitanja: jedan točan odgovor, više točnih odgovora, nadopunjavanje (bez razlike velikih i malih slova)
- vremensko ograničenje koje mjeri poslužitelj (preglednik samo prikazuje odbrojavanje i sam predaje kviz kad vrijeme istekne)
- vremenski prozor dostupnosti kviza
- prekinuti pokušaj može se nastaviti
- zaštita od dvostruke predaje
- pregled točnih odgovora nakon predaje

**CMS za kvizove** (kreator za svoje, administrator za sve):
- pregled i pretraživanje postojećih kvizova (naslov, sažetak, ključne riječi, kategorija, a administrator i autor) uz filtar po statusu (nacrt, objavljeno, povučeno)
- uređivač obogaćenog teksta
- slika (prijenos, zamjena, uklanjanje)
- nacrt, objava, povlačenje i brisanje uz potvrdu
- pitanja i odobravanje pitanja (kviz se može objaviti tek kad su sva pitanja odobrena)
- vlastita pitanja mogu se upisati već na obrascu „Novi kviz” (gumb „+ Dodaj još jedno pitanje”); kviz i pitanja spremaju se zajedno, u jednoj transakciji

**Administracija:**
- statistika: brojke i grafovi (rješavanja po danima, točnost po kategoriji, korisnici po ulogama, raspodjela ocjena, najrješavaniji kvizovi), svaki graf ima i tablični prikaz
- korisnici (uloge, aktivacija i deaktivacija)
- kategorije (brisanje zabranjeno dok sadrže kvizove)
- obavijesti (CMS s uređivačem, kategorija, nacrt/objava, poveznica na kviz)
- zahtjevi za ulogu kreatora

**Vlastiti REST API** `/api/v1`:
- JSON, a XML uz `?format=xml`
- autentifikacija tokenom (Bearer)
- validacija prema JSON Schemi
- dokumentacija: [docs/API.md](docs/API.md)
- interaktivna dokumentacija (Swagger UI, OpenAPI 3.1): `http://localhost/QuizHub/public/api/docs`, specifikacija u `docs/openapi.json`

**Vanjski servis Open Trivia DB:**
- uvoz pitanja uz vremensko ograničenje, cache, obradu pogrešaka i testni način za demonstraciju kvara
- dokumentacija: [docs/VANJSKI-SERVIS.md](docs/VANJSKI-SERVIS.md)

## Snimke zaslona

| Početna | Detalj kviza | Rješavanje |
|---|---|---|
| ![Početna](docs/snimke/1-pocetna.png) | ![Detalj kviza](docs/snimke/2-detalj-kviza.png) | ![Rješavanje](docs/snimke/3-rjesavanje.png) |

| CMS – moji kvizovi | Administracija – statistika | Swagger UI |
|---|---|---|
| ![Moji kvizovi](docs/snimke/4-moji-kvizovi.png) | ![Statistika](docs/snimke/5-admin-statistika.png) | ![Swagger](docs/snimke/6-swagger.png) |

## Struktura

```
public/           jedina mapa dostupna s weba: index.php (front controller i sve rute), assets, uploads
src/Core/         Router, Database (PDO), Auth, Csrf, Validator, View, Flash, Env, Paginator,
                  HtmlSanitizer, ImageUpload, ApiResponse (JSON/XML), JsonSchema
src/Models/       pristup bazi (samo pripremljeni upiti)
src/Controllers/  logika zahtjeva; Api/ = vlastiti REST API
src/Services/     klijent za vanjski servis (Open Trivia DB)
views/            HTML predlošci
config/           konfiguracija (čita .env)
database/         quiz_app.sql (struktura + testni podaci, jedan uvoz)
docs/             API.md, openapi.json, ER-dijagram.md, DIJAGRAMI.md, OBJASNJENJE-KODA.md (+ HTML verzije), VANJSKI-SERVIS.md, TESTOVI.md, schemas/ (JSON Schema), examples/
bin/              validate-schema.php (demonstracija provjere JSON Scheme), docs-html.php (HTML verzije dokumentacije)
tests/            run.php (automatizirani testovi)
storage/          logs/ (dnevnik pogrešaka), cache/ (spremljeni odgovori vanjskog servisa)
```
Korijenski `.htaccess` preusmjerava sve zahtjeve u `public/` i zabranjuje datoteke koje počinju točkom (`.env`). Mape izvan `public/` dodatno su zaštićene vlastitim `.htaccess` (`Require all denied`).

## Konfiguracija (`.env`)

| Ključ | Opis |
|---|---|
| `APP_DEBUG` | `true` prikazuje detalje pogreške (samo lokalno!). Na javnoj instalaciji mora biti `false`. |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | pristup bazi |
| `TRIVIA_TIMEOUT` | vremensko ograničenje zahtjeva prema Open Trivia DB (sekunde) |
| `TRIVIA_MOCK` | `timeout` \| `error` \| `invalid` za demonstraciju kvara; prazno za normalan rad |

`.env` je u `.gitignore` i ne smije se commitati.

## Testiranje

```bash
php tests/run.php                       # automatizirani testovi poslovne logike
php bin/validate-schema.php docs/schemas/quiz-create.schema.json docs/examples/quiz-valid.json
php bin/validate-schema.php docs/schemas/quiz-create.schema.json docs/examples/quiz-invalid.json
```
Pregled ručnih i API scenarija s očekivanim i dobivenim rezultatima: [docs/TESTOVI.md](docs/TESTOVI.md).

## Sigurnost

- `password_hash`/`password_verify` i hash nepostojeće lozinke, tako da prijava s nepoznatim e-mailom traje jednako dugo
- pripremljeni upiti svugdje (`ATTR_EMULATE_PREPARES = false`)
- CSRF token na svakom web POST-u (API ne koristi kolačiće, nego Bearer token)
- escapiranje izlaza (`e()`) i whitelist sanitizacija HTML-a iz uređivača
- `session_regenerate_id` pri prijavi i promjeni lozinke, sigurna odjava
- kolačić sesije s postavkama `HttpOnly`, `SameSite=Lax` i `Secure` na HTTPS-u
- deaktivacija računa odmah vrijedi i za otvorene sesije i za API tokene
- API tokeni u bazi samo kao SHA-256 hash, a korisnik ih vidi samo jednom
- provjera stvarnog tipa (finfo) i veličine slike, nasumično ime datoteke, zabrana izvršavanja u `uploads/`
- točni odgovori nikad se ne šalju pregledniku prije predaje, a vrijeme rješavanja mjeri poslužitelj
- pogreške se zapisuju u `storage/logs/app.log`, a korisnik vidi opću poruku (API vraća JSON 500 bez detalja)
- XML se samo generira (`XMLWriter`), ne parsira, pa nema rizika od vanjskih entiteta (XXE)
- na javnoj instalaciji obavezno koristiti HTTPS i `APP_DEBUG=false`

## Ograničenja i moguće nadogradnje

**Ograničenje:** uvoz pitanja iz vanjskog servisa Open Trivia DB moguć je samo po unaprijed zadanim kategorijama
servisa (24) i težini, a pitanja su na engleskom jeziku. Servis ne podržava pretragu, pa nije moguće dohvatiti
pitanja o proizvoljnoj temi zadanoj ključnim riječima.

**Moguća nadogradnja:** generiranje pitanja pomoću jezičnog modela (npr. Google Gemini API). Kreator bi upisao
ključne riječi, broj pitanja i težinu, a model bi sastavio pitanja s ponuđenim odgovorima na hrvatskom jeziku.
Pitanja bi se, kao i kod uvoza iz Open Trivia DB, spremala kao neodobrena, jer jezični model može pogriješiti.

Ova mogućnost je izrađena i testirana, ali je svjesno izostavljena: zahtijeva osobni API ključ, a ključ se ne smije
objaviti u javnom repozitoriju, pa bi ga svaka osoba koja pokreće aplikaciju (član tima, nastavnik) morala sama izraditi.
Besplatni servisi bez ključa nemaju jamstvo dostupnosti. U produkciji bi rješenje bio jedan ključ na poslužitelju,
zajednički za sve korisnike, a Open Trivia DB ostaje servis koji radi svima bez ikakvog podešavanja.

## Korišteni AI alati

**Claude (Anthropic)** korišten je za planiranje arhitekture, izradu dijelova koda (rješavanje kvizova, REST API,
integracija Open Trivia DB, obavijesti), testove i dokumentaciju. Sav kod je pregledan i ručno testiran
(vidi `docs/TESTOVI.md`). U AI alat nisu unošene lozinke, API ključevi ni stvarni osobni podaci.
