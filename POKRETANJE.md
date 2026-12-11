# Kako pokrenuti QuizHub na drugom računalu

Upute korak po korak za pokretanje na novom računalu. Projekt **nema** Composer ni Node ovisnosti, pa ne treba ništa instalirati osim XAMPP-a.

## Što je potrebno

| Što | Napomena |
|---|---|
| **XAMPP s PHP-om 8.1 ili novijim** | https://www.apachefriends.org. Stariji XAMPP s PHP-om 7.x **neće raditi**. Uključuje Apache, MySQL/MariaDB i phpMyAdmin. |
| **Internet** | Za uređivač teksta (Quill), Swagger UI i vanjski servis Open Trivia DB. Ostatak aplikacije radi i bez interneta. |
| **Preglednik** | Chrome, Edge ili Firefox |
| Git *(neobavezno)* | Samo ako se projekt preuzima s GitHuba (`git clone`). Inače je dovoljan zip. |
| VS Code *(neobavezno)* | Samo za uređivanje koda. Za pokretanje nije potreban. |

Potrebne PHP ekstenzije (`pdo_mysql`, `mbstring`, `fileinfo`, `curl`, `openssl`, `xmlwriter`, `dom`) u XAMPP-u su već uključene.

## Koraci

1. **Kopirajte projekt** u `C:\xampp\htdocs\QuizHub`. Raspakirajte zip ili pokrenite
   `git clone <adresa-repozitorija> C:\xampp\htdocs\QuizHub`.
   Mapa se može zvati i drukčije, jer aplikacija sama prepoznaje svoju putanju.
2. **Pokrenite XAMPP Control Panel** i kliknite *Start* kod **Apache** i **MySQL**.
3. **Uvezite bazu.** Otvorite `http://localhost/phpmyadmin`, zatim *Import* i redom uvezite:
   1. `database/schema.sql` (stvara bazu `quiz_app` i sve tablice)
   2. `database/seed.sql` (testni korisnici, kategorije, kvizovi, obavijesti)

   Ako želite **stvarne podatke** s izvornog računala (ono što je uneseno ručno), umjesto `seed.sql` uvezite
   `database/trenutni-podaci.sql`, ako postoji u zipu.

   Isto se može napraviti i iz naredbenog retka:
   ```
   C:\xampp\mysql\bin\mysql -u root < database\schema.sql
   C:\xampp\mysql\bin\mysql -u root < database\seed.sql
   ```
4. **Postavke:** kopirajte datoteku `.env.example` u `.env`. Za XAMPP ne treba ništa mijenjati
   (korisnik `root`, prazna lozinka, baza `quiz_app`).
5. **Otvorite** `http://localhost/QuizHub/`. Adresa automatski preusmjerava na `public/`.

## Provjera da sve radi

- Prijava: `admin@kviz.test`, lozinka `Test1234!` (ostali testni računi navedeni su u `README.md`).
- API dokumentacija (Swagger): `http://localhost/QuizHub/public/api/docs`
- Automatski testovi: `C:\xampp\php\php.exe tests\run.php` (svi trebaju proći)

## Česti problemi

| Problem | Rješenje |
|---|---|
| Apache se ne pokreće (port 80 zauzet) | Port obično zauzima IIS ili Skype. U PowerShellu kao administrator pokrenite `net stop w3svc`. Druga mogućnost: u `C:\xampp\apache\conf\httpd.conf` promijenite `Listen 80` u `Listen 8080` i otvorite `http://localhost:8080/QuizHub/`. |
| MySQL se ne pokreće (port 3306 zauzet) | Zatvorite drugi MySQL ili MariaDB koji radi na računalu, ili promijenite port i upišite ga u `.env` (`DB_PORT`). |
| „Greška pri spajanju na bazu” | Baza nije uvezena (korak 3) ili `.env` ne postoji (korak 4). |
| Stranica 404 za sve osim početne | U `httpd.conf` mora biti uključen `mod_rewrite` i `AllowOverride All`. U XAMPP-u je to zadano. |
| Nema slika kvizova | Slike iz `public/uploads/` ne nalaze se na GitHubu. Kopirajte tu mapu ručno ili ponovno uploadajte slike. |
| Nema uređivača teksta ili Swaggera | Nema interneta (učitavaju se s CDN-a). Umjesto uređivača ostaje obično tekstualno polje. |
