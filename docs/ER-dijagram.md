# ER dijagram baze `quiz_app`

Baza ima **18 tablica**. Stvara se jednom skriptom, `database/quiz_app.sql` (1. dio: struktura, 2. dio: testni podaci).
GitHub dijagrame prikazuje automatski (Mermaid). Lokalno otvorite **`docs/er-dijagram.html`** u pregledniku
(izrađuje se naredbom `php bin/docs-html.php`; za crtanje treba internet). Sličan dijagram nacrta i phpMyAdmin:
baza `quiz_app` → *Više* → *Dizajner*.

Sadržaj:
1. Kako čitati dijagram
2. Pregled svih tablica
3. Korisnici, uloge i pristup
4. Kvizovi, pitanja i odgovori
5. Rješavanje, ocjene i izazovi
6. Prijatelji, obavijesti i novosti
7. Kviz dana
8. Primjer: što se upiše u bazu kad netko riješi kviz
9. Pravila brisanja povezanih zapisa
10. Transakcije

---

## 1. Kako čitati dijagram

- Svaki pravokutnik je **tablica**, a redovi u njemu su **stupci** (tip, naziv, oznaka).
- **PK** (primarni ključ): jedinstveni broj retka, najčešće `id`.
- **FK** (strani ključ): stupac koji pokazuje na `id` u drugoj tablici. Npr. `quizzes.author_id` → `users.id` znači „autor ovog kviza je taj korisnik”.
- **UK** (jedinstveni ključ): vrijednost se ne smije ponoviti (npr. dva korisnika ne mogu imati isti e-mail).
- Crta između tablica je **veza**, a oznake na krajevima govore koliko redaka sudjeluje:
  - dvije crtice na kraju: **točno jedan** (npr. kviz ima točno jednog autora),
  - kružić i crtica: **nula ili jedan** (strani ključ smije biti `NULL`),
  - „vilica” s kružićem: **nula ili više** (npr. korisnik može imati 0, 1 ili 100 kvizova).
- Najčešća veza je **jedan prema više**: jedan korisnik → više kvizova, jedan kviz → više pitanja, jedno pitanje → više odgovora.
- Tekst na crti (npr. „autor”) opisuje vezu.

Veza **više prema više** (npr. „korisnici su prijatelji s korisnicima”, „korisnik je pročitao novosti”) rješava se
**međutablicom**: `friendships` i `announcement_reads` imaju dva strana ključa.

## 2. Pregled svih tablica

Samo veze, bez stupaca. Središte baze su **`users`** i **`quizzes`**: gotovo sve ostale tablice pokazuju na jednu od njih ili na obje.

```mermaid
erDiagram
    roles ||--o{ users : "uloga"
    users ||--o{ creator_requests : "traži ulogu"
    users ||--o{ api_tokens : "posjeduje"
    users ||--o{ quizzes : "autor"
    categories ||--o{ quizzes : "sadrži"
    quizzes ||--o{ questions : "ima"
    questions ||--o{ answers : "ima"
    users ||--o{ quiz_attempts : "rješava"
    quizzes ||--o{ quiz_attempts : "rješava se"
    quiz_attempts ||--o{ attempt_answers : "sadrži"
    questions ||--o{ attempt_answers : "odgovor na"
    users ||--o{ quiz_ratings : "ocjenjuje"
    quizzes ||--o{ quiz_ratings : "ocijenjen"
    users ||--o{ challenges : "izaziva / izazvan"
    quizzes ||--o{ challenges : "izazov za"
    quiz_attempts ||--o{ challenges : "rezultat"
    users ||--o{ friendships : "šalje / prima"
    users ||--o{ notifications : "prima"
    users ||--o{ announcements : "autor"
    quizzes |o--o{ announcements : "povezan"
    categories |o--o{ announcements : "razvrstava"
    users ||--o{ announcement_reads : "pročitao"
    announcements ||--o{ announcement_reads : "pročitana"
    users ||--o{ daily_proposals : "predlaže"
    quizzes ||--o{ daily_proposals : "predložen"
    quizzes ||--o{ daily_quizzes : "kviz dana"
    daily_proposals |o--o| daily_quizzes : "odobren za dan"
```

| Skupina | Tablice | Čemu služi |
|---|---|---|
| Korisnici | `roles`, `users`, `creator_requests`, `api_tokens` | tko je tko, uloge, zahtjev za kreatora, API tokeni |
| Sadržaj | `categories`, `quizzes`, `questions`, `answers` | kvizovi sa svojim pitanjima i odgovorima |
| Rješavanje | `quiz_attempts`, `attempt_answers`, `quiz_ratings`, `challenges` | pokušaji, rezultati, ocjene, izazovi prijateljima |
| Društveno | `friendships`, `notifications`, `announcements`, `announcement_reads` | prijatelji, zvonce, novosti |
| Kviz dana | `daily_proposals`, `daily_quizzes` | prijedlozi kreatora i raspored po danima |

## 3. Korisnici, uloge i pristup

Svaki korisnik ima **točno jednu ulogu** (`role_id`). Uloge su tri retka u tablici `roles`: `user`, `creator`, `admin`.
Promjena uloge je samo promjena broja u `users.role_id`. Korisnici se ne brišu nego deaktiviraju (`is_active = 0`).

```mermaid
erDiagram
    roles ||--o{ users : "uloga"
    users ||--o{ creator_requests : "traži ulogu kreatora"
    users ||--o{ api_tokens : "posjeduje"

    roles {
        tinyint id PK
        varchar name UK "user, creator, admin"
        varchar label "naziv za prikaz"
    }
    users {
        int id PK
        varchar username UK
        varchar email UK
        varchar password_hash "bcrypt, nikad lozinka"
        tinyint role_id FK
        tinyint is_active "0 = deaktiviran"
        datetime email_verified_at "NULL"
        char verification_token "NULL"
        datetime created_at
        datetime updated_at
    }
    creator_requests {
        int id PK
        int user_id FK
        enum status "pending, approved, rejected"
        datetime created_at
        datetime decided_at "NULL"
    }
    api_tokens {
        int id PK
        int user_id FK
        varchar name
        char token_hash UK "SHA-256 tokena"
        datetime created_at
        datetime last_used_at "NULL"
    }
```

- `creator_requests`: korisnik pošalje zahtjev (`pending`), admin ga odobri (tada se i `users.role_id` mijenja u kreatora) ili odbije.
- `api_tokens`: u bazi je samo **hash** tokena. Pravi token korisnik vidi jednom, pri izradi.

## 4. Kvizovi, pitanja i odgovori

Lanac **kviz → pitanja → odgovori**. Kviz pripada jednoj kategoriji i ima jednog autora.

```mermaid
erDiagram
    users ||--o{ quizzes : "autor"
    categories ||--o{ quizzes : "sadrži"
    quizzes ||--o{ questions : "ima"
    questions ||--o{ answers : "ima"

    users {
        int id PK
        varchar username
    }
    categories {
        int id PK
        varchar name UK
        varchar slug UK "za URL"
        varchar description "NULL"
    }
    quizzes {
        int id PK
        int author_id FK
        int category_id FK
        varchar title
        varchar summary "sažetak"
        mediumtext content "HTML iz editora"
        varchar keywords "za pretragu"
        varchar image_path "NULL"
        enum status "draft, published, withdrawn"
        datetime available_from "NULL"
        datetime available_until "NULL"
        int time_limit_seconds "NULL = bez limita"
        tinyint single_attempt "1 = samo jedan pokušaj"
        tinyint friends_only "1 = vide samo prijatelji autora"
        datetime created_at
        datetime updated_at
        datetime published_at "NULL"
    }
    questions {
        int id PK
        int quiz_id FK
        enum type "single_choice, multiple_choice, fill_in"
        text question_text
        smallint position "redoslijed"
        tinyint approved "0 = čeka odobrenje"
    }
    answers {
        int id PK
        int question_id FK
        varchar answer_text
        tinyint is_correct "1 = točan"
    }
```

- Točan odgovor nije posebna tablica nego oznaka `answers.is_correct = 1`.
- Kod `fill_in` pitanja svaki red s `is_correct = 1` je jedan prihvatljiv upisani odgovor.
- Pitanja iz Open Trivia DB dolaze s `approved = 0` i ne prikazuju se dok ih kreator ne odobri.
- Javno se vide samo kvizovi sa `status = 'published'`.

## 5. Rješavanje, ocjene i izazovi

Kad korisnik krene rješavati, nastaje redak u `quiz_attempts`. Pri predaji se za svako pitanje upiše redak u
`attempt_answers`, a u pokušaj se upišu bodovi, točnost i vrijeme.

```mermaid
erDiagram
    users ||--o{ quiz_attempts : "rješava"
    quizzes ||--o{ quiz_attempts : "rješava se"
    quiz_attempts ||--o{ attempt_answers : "sadrži"
    questions ||--o{ attempt_answers : "odgovor na"
    users ||--o{ quiz_ratings : "ocjenjuje"
    quizzes ||--o{ quiz_ratings : "ocijenjen"
    quizzes ||--o{ challenges : "izazov za"
    users ||--o{ challenges : "challenger_id / challenged_id"
    quiz_attempts ||--o{ challenges : "rezultat izazivača / izazvanog"

    quiz_attempts {
        int id PK
        int quiz_id FK
        int user_id FK
        smallint score "točnih"
        smallint total "ukupno pitanja"
        decimal accuracy "postotak"
        int time_taken_seconds "NULL"
        datetime started_at
        datetime finished_at "NULL = u tijeku"
    }
    attempt_answers {
        int id PK
        int attempt_id FK
        int question_id FK
        text given_answer "JSON"
        tinyint is_correct
    }
    quiz_ratings {
        int id PK
        int quiz_id FK
        int user_id FK
        tinyint rating "1-5, CHECK"
        varchar comment "NULL"
        datetime created_at
        datetime updated_at
    }
    challenges {
        int id PK
        int quiz_id FK
        int challenger_id FK "tko izaziva"
        int challenged_id FK "koga izaziva"
        int challenger_attempt_id FK
        int challenged_attempt_id FK "NULL dok ne riješi"
        enum status "pending, completed, declined"
        datetime created_at
        datetime completed_at "NULL"
    }
```

- `quiz_attempts.finished_at = NULL` znači da je pokušaj u tijeku. Ljestvica broji samo završene pokušaje.
- `attempt_answers` ima jedinstveni ključ (`attempt_id`, `question_id`): na jedno pitanje u pokušaju postoji samo jedan odgovor.
- `quiz_ratings` ima jedinstveni ključ (`quiz_id`, `user_id`): jedna ocjena po korisniku i kvizu (može se izmijeniti).
- `challenges` dvaput pokazuje na `users` (izazivač i izazvani) i dvaput na `quiz_attempts` (njihovi rezultati). CHECK ne dopušta da netko izazove sam sebe.

## 6. Prijatelji, obavijesti i novosti

```mermaid
erDiagram
    users ||--o{ friendships : "requester_id (šalje)"
    users ||--o{ friendships : "addressee_id (prima)"
    users ||--o{ notifications : "prima"
    users ||--o{ announcements : "autor (admin)"
    quizzes |o--o{ announcements : "povezan kviz"
    categories |o--o{ announcements : "kategorija"
    users ||--o{ announcement_reads : "pročitao"
    announcements ||--o{ announcement_reads : "pročitana"

    friendships {
        int id PK
        int requester_id FK
        int addressee_id FK
        enum status "pending, accepted"
        datetime created_at
    }
    notifications {
        int id PK
        int user_id FK
        varchar type
        varchar message
        varchar link "NULL"
        tinyint is_read
        datetime created_at
    }
    announcements {
        int id PK
        int author_id FK
        int quiz_id FK "NULL"
        int category_id FK "NULL = Općenito"
        varchar title
        mediumtext content
        enum status "draft, published"
        datetime created_at
        datetime updated_at
        datetime published_at "NULL"
        date daily_day UK "NULL; samo novost Kviz dana"
    }
    announcement_reads {
        int user_id PK, FK
        int announcement_id PK, FK
        datetime read_at
    }
```

- **Prijateljstvo je jedan redak** za dvoje ljudi. Dok je `pending`, to je zahtjev; kad se prihvati, postaje `accepted`. Zato upit za „moje prijatelje” traži korisnika u oba stupca (`requester_id` ILI `addressee_id`).
- `notifications`: osobne obavijesti u zvoncu (zahtjev za prijateljstvo, izazov, prijatelj objavio kviz...).
- `announcements`: javne novosti koje piše admin. `announcement_reads` pamti tko je koju novost već vidio, pa se ona više ne pojavljuje u zvoncu. Primarni ključ je par (`user_id`, `announcement_id`).
- `announcements.daily_day`: popunjen samo kod automatske novosti „Kviz dana” koju održava `DailyAnnouncement::sync()`. Stupac je UNIQUE, a stara se novost briše kad se promijeni dan ili današnji kviz, pa postoji najviše jedna. Njezine oznake „pročitano” brišu se kaskadno.

## 7. Kviz dana

```mermaid
erDiagram
    users ||--o{ daily_proposals : "predlaže (kreator)"
    quizzes ||--o{ daily_proposals : "predložen"
    quizzes ||--o{ daily_quizzes : "kviz dana"
    users |o--o{ daily_quizzes : "chosen_by (admin)"
    daily_proposals |o--o| daily_quizzes : "odobren za dan"

    daily_proposals {
        int id PK
        int quiz_id FK
        int user_id FK "kreator"
        varchar note "NULL"
        enum status "pending, accepted, rejected"
        datetime created_at
        datetime decided_at "NULL"
        int decided_by FK "NULL, admin"
    }
    daily_quizzes {
        date day PK "jedan kviz po danu"
        int quiz_id FK
        int chosen_by FK "NULL"
        int proposal_id FK "NULL"
        datetime created_at
    }
```

- Primarni ključ `daily_quizzes` je **datum** (`day`), pa jedan dan ne može imati dva kviza.
- Kreator kviz samo predlaže (`daily_proposals`). Kad ga admin odobri za neki datum, nastaje redak u `daily_quizzes`.
- Za dan bez retka aplikacija sama bira objavljeni kviz.

## 8. Primjer: što se upiše u bazu kad netko riješi kviz

Korisnik **ana** (users.id = 3) rješava kviz **„Planeti”** (quizzes.id = 2) koji ima 3 pitanja:

1. Klik na „Započni”: novi redak u `quiz_attempts` (`quiz_id = 2`, `user_id = 3`, `started_at = sada`, `finished_at = NULL`).
2. Klik na „Predaj”: u **jednoj transakciji**
   - 3 retka u `attempt_answers` (po jedan za svako pitanje, s `is_correct` 0 ili 1),
   - u retku pokušaja se postave `score = 2`, `total = 3`, `accuracy = 66.67`, `time_taken_seconds` i `finished_at`.
3. Ako je ana bila izazvana, u `challenges` se upiše `challenged_attempt_id` i status postaje `completed`, a izazivač dobije redak u `notifications`.
4. Nakon toga smije ocijeniti kviz: redak u `quiz_ratings` (`quiz_id = 2`, `user_id = 3`, `rating` 1–5).

Ljestvica kviza je samo upit nad `quiz_attempts` za `quiz_id = 2`, poredan po točnosti pa po vremenu.

## 9. Pravila brisanja povezanih zapisa

Što se dogodi s povezanim recima kad se obriše redak na koji pokazuju:
- **CASCADE**: brišu se i oni,
- **SET NULL**: ostaju, ali strani ključ postaje `NULL`,
- **RESTRICT**: brisanje se odbija dok povezani reci postoje.

| Veza | Pravilo | Obrazloženje |
|---|---|---|
| `categories` → `quizzes` | **RESTRICT** | Kategorija se ne može obrisati dok sadrži kvizove (aplikacija to javlja porukom). |
| `users` → `quizzes`, `announcements` | **RESTRICT** | Korisnici se ne brišu nego deaktiviraju (`is_active = 0`), pa autorstvo ostaje sačuvano. |
| `quizzes` → `questions` → `answers` | **CASCADE** | Brisanjem kviza brišu se i njegova pitanja i odgovori. |
| `quizzes` → `quiz_attempts` → `attempt_answers` | **CASCADE** | Rezultati obrisanog kviza nemaju smisla. |
| `quizzes` → `announcements.quiz_id` | **SET NULL** | Obavijest ostaje, samo gubi poveznicu na kviz. |
| `quizzes`, `users` → `quiz_ratings` | **CASCADE** | Ocjena nema smisla bez kviza ili korisnika. Jedinstveni ključ (`quiz_id`, `user_id`): jedna ocjena po korisniku. |
| `quizzes`, `users`, `quiz_attempts` → `challenges` | **CASCADE** (rezultat izazvanog: **SET NULL**) | Izazov ovisi o kvizu, sudionicima i rezultatu izazivača. |
| `quizzes` → `daily_quizzes`, `daily_proposals` | **CASCADE** | Obrisani kviz nestaje iz rasporeda i prijedloga; povučeni ostaje zapisan, ali se taj dan bira automatski. |
| `users` → `daily_proposals.decided_by`, `daily_quizzes.chosen_by` | **SET NULL** | Zapis o odluci ostaje i bez admina koji ju je donio. |
| `categories` → `announcements.category_id` | **SET NULL** | Obavijest obrisane kategorije postaje „Općenito”; kategorija s kvizovima ionako se ne može obrisati. |
| `users` → `api_tokens`, `creator_requests`, `notifications`, `friendships`, `quiz_attempts` | **CASCADE** | Podaci vezani isključivo uz korisnika. |
| `users`, `announcements` → `announcement_reads` | **CASCADE** | Zapis „korisnik je vidio novost” (skriva je iz prozorčića sa zvoncem) nema smisla bez korisnika ili obavijesti. Složeni primarni ključ (`user_id`, `announcement_id`). |

## 10. Transakcije

Transakcija znači „sve ili ništa”: ako jedan korak ne uspije, poništavaju se i svi prethodni.

- spremanje pitanja zajedno s odgovorima (`Question::create`, `update`)
- novi kviz zajedno s pitanjima upisanima na obrascu (`QuizManageController::store`)
- uvoz više pitanja iz vanjskog servisa (`Question::createMany`)
- predaja kviza: svi odgovori i rezultat, uz `SELECT ... FOR UPDATE` protiv dvostruke predaje (`Attempt::finish`)
- odluka o zahtjevu za ulogu kreatora: promjena uloge i statusa zahtjeva (`CreatorRequest`)
