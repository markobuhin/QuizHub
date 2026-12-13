# ER dijagram baze `quiz_app`

GitHub ovaj dijagram prikazuje automatski (Mermaid). Baza se stvara jednom skriptom, `database/quiz_app.sql` (1. dio: struktura, 2. dio: testni podaci).
Isti dijagram nacrta i phpMyAdmin nakon uvoza: baza `quiz_app` → *Više* → *Dizajner*.

```mermaid
erDiagram
    roles ||--o{ users : "ima"
    users ||--o{ quizzes : "autor"
    users ||--o{ quiz_attempts : "rješava"
    users ||--o{ creator_requests : "traži ulogu"
    users ||--o{ api_tokens : "posjeduje"
    users ||--o{ announcements : "autor"
    users ||--o{ notifications : "prima"
    users ||--o{ announcement_reads : "pročitao"
    announcements ||--o{ announcement_reads : "pročitana"
    users ||--o{ friendships : "šalje"
    users ||--o{ friendships : "prima"
    categories ||--o{ quizzes : "sadrži"
    categories |o--o{ announcements : "razvrstava"
    quizzes ||--o{ questions : "ima"
    quizzes ||--o{ quiz_attempts : "rješava se"
    quizzes |o--o{ announcements : "povezan"
    questions ||--o{ answers : "ima"
    quiz_attempts ||--o{ attempt_answers : "sadrži"
    questions ||--o{ attempt_answers : "odgovoreno"
    quizzes ||--o{ quiz_ratings : "ocjenjuje se"
    quizzes ||--o{ daily_quizzes : "kviz dana"
    quizzes ||--o{ daily_proposals : "predložen"
    users ||--o{ daily_proposals : "predlaže"
    daily_proposals |o--o| daily_quizzes : "odobren za dan"
    users ||--o{ quiz_ratings : "ocjenjuje"
    quizzes ||--o{ challenges : "izazov za"
    users ||--o{ challenges : "izaziva / izazvan"
    quiz_attempts ||--o{ challenges : "rezultat"

    roles {
        tinyint id PK
        varchar name UK "user, creator, admin"
        varchar label
    }
    users {
        int id PK
        varchar username UK
        varchar email UK
        varchar password_hash
        tinyint role_id FK
        tinyint is_active
        datetime created_at
        datetime updated_at
    }
    creator_requests {
        int id PK
        int user_id FK
        enum status "pending, approved, rejected"
        datetime created_at
        datetime decided_at
    }
    api_tokens {
        int id PK
        int user_id FK
        varchar name
        char token_hash UK "SHA-256"
        datetime last_used_at
    }
    categories {
        int id PK
        varchar name UK
        varchar slug UK
        varchar description
    }
    quizzes {
        int id PK
        int author_id FK
        int category_id FK
        varchar title
        varchar summary
        mediumtext content
        varchar keywords
        varchar image_path
        enum status "draft, published, withdrawn"
        datetime available_from
        datetime available_until
        int time_limit_seconds
        datetime created_at
        datetime updated_at
        datetime published_at
    }
    questions {
        int id PK
        int quiz_id FK
        enum type "single_choice, multiple_choice, fill_in"
        text question_text
        smallint position
        tinyint approved
    }
    answers {
        int id PK
        int question_id FK
        varchar answer_text
        tinyint is_correct
    }
    quiz_attempts {
        int id PK
        int quiz_id FK
        int user_id FK
        smallint score
        smallint total
        decimal accuracy
        int time_taken_seconds
        datetime started_at
        datetime finished_at
    }
    attempt_answers {
        int id PK
        int attempt_id FK
        int question_id FK
        text given_answer "JSON"
        tinyint is_correct
    }
    announcements {
        int id PK
        int author_id FK
        int quiz_id FK "NULL"
        int category_id FK "NULL"
        varchar title
        mediumtext content
        enum status "draft, published"
        datetime created_at
        datetime updated_at
        datetime published_at
    }
    announcement_reads {
        int user_id PK, FK
        int announcement_id PK, FK
        datetime read_at
    }
    notifications {
        int id PK
        int user_id FK
        varchar type
        varchar message
        tinyint is_read
    }
    friendships {
        int id PK
        int requester_id FK
        int addressee_id FK
        enum status "pending, accepted"
    }
    daily_quizzes {
        date day PK
        int quiz_id FK
        int chosen_by FK "admin"
        int proposal_id FK "NULL"
    }
    daily_proposals {
        int id PK
        int quiz_id FK
        int user_id FK "kreator"
        varchar note "NULL"
        enum status "pending, accepted, rejected"
        int decided_by FK "NULL"
    }
    quiz_ratings {
        int id PK
        int quiz_id FK
        int user_id FK
        tinyint rating "1-5, CHECK"
        varchar comment "NULL"
        datetime updated_at
    }
    challenges {
        int id PK
        int quiz_id FK
        int challenger_id FK
        int challenged_id FK
        int challenger_attempt_id FK
        int challenged_attempt_id FK "NULL"
        enum status "pending, completed, declined"
        datetime completed_at
    }
```

## Pravila brisanja povezanih zapisa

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
| `categories` → `announcements.category_id` | **SET NULL** | Obavijest obrisane kategorije postaje „Općenito”; kategorija s kvizovima ionako se ne može obrisati. |
| `users` → `api_tokens`, `creator_requests`, `notifications`, `friendships`, `quiz_attempts` | **CASCADE** | Podaci vezani isključivo uz korisnika. |
| `users`, `announcements` → `announcement_reads` | **CASCADE** | Zapis „korisnik je vidio novost” (skriva je iz prozorčića sa zvoncem) nema smisla bez korisnika ili obavijesti. Složeni primarni ključ (`user_id`, `announcement_id`). |

## Transakcije

- spremanje pitanja zajedno s odgovorima (`Question::create`, `update`)
- uvoz više pitanja iz vanjskog servisa (`Question::createMany`)
- predaja kviza: svi odgovori i rezultat, uz `SELECT ... FOR UPDATE` protiv dvostruke predaje (`Attempt::finish`)
- odluka o zahtjevu za ulogu kreatora: promjena uloge i statusa zahtjeva (`CreatorRequest`)
