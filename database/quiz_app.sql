-- =====================================================================
-- QuizHub: kompletna baza podataka (MySQL 8 / MariaDB 10.4+, XAMPP)
--
-- Jedan uvoz napravi sve: bazu quiz_app, 18 tablica s vezama i testne podatke.
--   phpMyAdmin -> Import -> odaberi ovu datoteku -> Import
--   ili iz naredbenog retka: vidi POKRETANJE.md
--
-- Skriptu je sigurno pokrenuti vise puta: brise i ponovno stvara tablice
-- (POZOR: time se brisu i svi podaci u bazi quiz_app).
--
-- Sadrzaj:
--   1. STRUKTURA      tablice, kljucevi, strani kljucevi (ER dijagram: docs/ER-dijagram.md)
--   2. TESTNI PODACI  korisnici, kategorije, kvizovi, pitanja, rezultati, prijatelji...
--
-- Testni racuni (lozinka za sve: Test1234!), nema stvarnih osobnih podataka:
--   admin@kviz.test      administrator
--   kreator@kviz.test    kreator (urednik)
--   korisnik@kviz.test   registrirani korisnik (ima prijatelje i zahtjeve)
--   korisnik2@kviz.test  registrirani korisnik (zahtjev za kreatora na cekanju)
--   neaktivan@kviz.test  deaktiviran racun (prijava mora biti odbijena)
--   ana, luka            kreatori;  ivan, petra, maja, tomislav, ema, filip  korisnici
--                        (svi @kviz.test, za isprobavanje prijateljstava)
-- =====================================================================


-- #####################################################################
-- 1. STRUKTURA
-- #####################################################################
CREATE DATABASE IF NOT EXISTS quiz_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE quiz_app;
-- Uvoz iz naredbenog retka inače može krivo pročitati hrvatska slova (č, ć, ž, š, đ).
SET NAMES utf8mb4;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS announcement_reads, daily_quizzes, daily_proposals, challenges, quiz_ratings, attempt_answers, quiz_attempts, answers, questions, notifications,
    announcements, friendships, api_tokens, creator_requests, quizzes, categories, users, roles;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- Uloge: user (registrirani korisnik), creator (urednik), admin
-- ---------------------------------------------------------------------
CREATE TABLE roles (
    id    TINYINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name  VARCHAR(20) NOT NULL UNIQUE,
    label VARCHAR(50) NOT NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Korisnici. Racuni se ne brisu nego deaktiviraju (is_active = 0).
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    username           VARCHAR(50)  NOT NULL UNIQUE,
    email              VARCHAR(255) NOT NULL UNIQUE,
    password_hash      VARCHAR(255) NOT NULL,
    role_id            TINYINT UNSIGNED NOT NULL,
    is_active          TINYINT(1) NOT NULL DEFAULT 1,
    email_verified_at  DATETIME NULL,
    verification_token CHAR(64) NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB;

-- Korisnik trazi ulogu kreatora, admin odobrava ili odbija
CREATE TABLE creator_requests (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    status     ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_at DATETIME NULL,
    CONSTRAINT fk_creq_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Tokeni za vlastiti REST API (u bazi je samo SHA-256 hash tokena)
CREATE TABLE api_tokens (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id      INT UNSIGNED NOT NULL,
    name         VARCHAR(100) NOT NULL,
    token_hash   CHAR(64) NOT NULL UNIQUE,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    last_used_at DATETIME NULL,
    CONSTRAINT fk_token_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Prijatelji (jedan red po zahtjevu; CHECK sprjecava prijateljstvo sa samim sobom)
-- ---------------------------------------------------------------------
CREATE TABLE friendships (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requester_id INT UNSIGNED NOT NULL,
    addressee_id INT UNSIGNED NOT NULL,
    status       ENUM('pending','accepted') NOT NULL DEFAULT 'pending',
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_friend_pair (requester_id, addressee_id),
    CONSTRAINT fk_fr_requester FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_fr_addressee FOREIGN KEY (addressee_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT chk_not_self CHECK (requester_id <> addressee_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Kategorije (brisanje je zabranjeno dok kategorija sadrzi kvizove: RESTRICT)
-- ---------------------------------------------------------------------
CREATE TABLE categories (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name        VARCHAR(80) NOT NULL UNIQUE,
    slug        VARCHAR(100) NOT NULL UNIQUE,
    description VARCHAR(255) NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Kvizovi (ekvivalent "vijesti" iz uputa)
--   summary    = sazetak, content = sadrzaj iz rich text editora (sanitizirani HTML)
--   available_from/until = vremenski prozor u kojem se kviz moze rjesavati
-- ---------------------------------------------------------------------
CREATE TABLE quizzes (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    author_id          INT UNSIGNED NOT NULL,
    category_id        INT UNSIGNED NOT NULL,
    title              VARCHAR(150) NOT NULL,
    summary            VARCHAR(300) NOT NULL,
    content            MEDIUMTEXT NULL,
    keywords           VARCHAR(255) NULL,
    image_path         VARCHAR(255) NULL,
    status             ENUM('draft','published','withdrawn') NOT NULL DEFAULT 'draft',
    available_from     DATETIME NULL,
    available_until    DATETIME NULL,
    time_limit_seconds INT UNSIGNED NULL,
    single_attempt     TINYINT(1) NOT NULL DEFAULT 0,   -- 1 = svaki korisnik kviz rješava samo jednom
    friends_only       TINYINT(1) NOT NULL DEFAULT 0,   -- 1 = kviz vide samo autor, njegovi prijatelji i administrator
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    published_at       DATETIME NULL,
    CONSTRAINT fk_quiz_author   FOREIGN KEY (author_id)   REFERENCES users(id),
    CONSTRAINT fk_quiz_category FOREIGN KEY (category_id) REFERENCES categories(id),
    KEY idx_quiz_status (status, published_at),
    FULLTEXT KEY ft_quiz_search (title, summary, keywords)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Pitanja. approved = 0 dok ih kreator ne odobri (vazno za pitanja iz AI-ja).
--   single_choice   jedan tocan odgovor
--   multiple_choice vise tocnih odgovora
--   fill_in         nadopunjavanje: svaki red u answers s is_correct = 1
--                   je jedan prihvatljiv odgovor (usporedba bez razlike velikih/malih slova)
-- ---------------------------------------------------------------------
CREATE TABLE questions (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quiz_id       INT UNSIGNED NOT NULL,
    type          ENUM('single_choice','multiple_choice','fill_in') NOT NULL,
    question_text TEXT NOT NULL,
    position      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    approved      TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT fk_q_quiz FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE,
    KEY idx_q_quiz (quiz_id, position)
) ENGINE=InnoDB;

CREATE TABLE answers (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    question_id INT UNSIGNED NOT NULL,
    answer_text VARCHAR(500) NOT NULL,
    is_correct  TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT fk_a_question FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Pokusaji rjesavanja. started_at sluzi za mjerenje vremena (timer),
-- finished_at je NULL dok pokusaj nije zavrsen.
-- ---------------------------------------------------------------------
CREATE TABLE quiz_attempts (
    id                 INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quiz_id            INT UNSIGNED NOT NULL,
    user_id            INT UNSIGNED NOT NULL,
    score              SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    total              SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    accuracy           DECIMAL(5,2) NOT NULL DEFAULT 0,
    time_taken_seconds INT UNSIGNED NULL,
    started_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    finished_at        DATETIME NULL,
    CONSTRAINT fk_att_quiz FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE,
    CONSTRAINT fk_att_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    KEY idx_att_leaderboard (quiz_id, accuracy, time_taken_seconds),
    KEY idx_att_user (user_id, quiz_id)
) ENGINE=InnoDB;

CREATE TABLE attempt_answers (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    attempt_id   INT UNSIGNED NOT NULL,
    question_id  INT UNSIGNED NOT NULL,
    given_answer TEXT NULL,
    is_correct   TINYINT(1) NOT NULL DEFAULT 0,
    CONSTRAINT fk_aa_attempt  FOREIGN KEY (attempt_id)  REFERENCES quiz_attempts(id) ON DELETE CASCADE,
    CONSTRAINT fk_aa_question FOREIGN KEY (question_id) REFERENCES questions(id) ON DELETE CASCADE,
    UNIQUE KEY uq_attempt_question (attempt_id, question_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Ocjene i komentari kvizova: jedan zapis po korisniku i kvizu (može se izmijeniti).
-- Ocjenjivati smije samo korisnik koji je kviz riješio (provjerava aplikacija).
-- ---------------------------------------------------------------------
CREATE TABLE quiz_ratings (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quiz_id    INT UNSIGNED NOT NULL,
    user_id    INT UNSIGNED NOT NULL,
    rating     TINYINT UNSIGNED NOT NULL,
    comment    VARCHAR(1000) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_rating_user (quiz_id, user_id),
    CONSTRAINT fk_rat_quiz FOREIGN KEY (quiz_id) REFERENCES quizzes(id) ON DELETE CASCADE,
    CONSTRAINT fk_rat_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT chk_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Izazovi prijatelju: izazivač šalje svoj najbolji rezultat, izazvani rješava kviz,
-- a rezultati se uspoređuju (točnost, pa vrijeme).
-- ---------------------------------------------------------------------
CREATE TABLE challenges (
    id                    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quiz_id               INT UNSIGNED NOT NULL,
    challenger_id         INT UNSIGNED NOT NULL,
    challenged_id         INT UNSIGNED NOT NULL,
    challenger_attempt_id INT UNSIGNED NOT NULL,
    challenged_attempt_id INT UNSIGNED NULL,
    status                ENUM('pending','completed','declined') NOT NULL DEFAULT 'pending',
    created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at          DATETIME NULL,
    CONSTRAINT fk_ch_quiz       FOREIGN KEY (quiz_id)               REFERENCES quizzes(id)       ON DELETE CASCADE,
    CONSTRAINT fk_ch_challenger FOREIGN KEY (challenger_id)         REFERENCES users(id)         ON DELETE CASCADE,
    CONSTRAINT fk_ch_challenged FOREIGN KEY (challenged_id)         REFERENCES users(id)         ON DELETE CASCADE,
    CONSTRAINT fk_ch_att1       FOREIGN KEY (challenger_attempt_id) REFERENCES quiz_attempts(id) ON DELETE CASCADE,
    CONSTRAINT fk_ch_att2       FOREIGN KEY (challenged_attempt_id) REFERENCES quiz_attempts(id) ON DELETE SET NULL,
    CONSTRAINT chk_ch_not_self  CHECK (challenger_id <> challenged_id),
    KEY idx_ch_challenged (challenged_id, status),
    KEY idx_ch_challenger (challenger_id, status)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Kviz dana: raspored koji određuje administrator (jedan kviz po danu).
-- Kreatori kviz mogu samo predložiti (daily_proposals), a admin prijedlog odobri za datum ili odbije.
-- Za dane bez zapisa aplikacija automatski bira objavljeni kviz.
-- ---------------------------------------------------------------------
CREATE TABLE daily_proposals (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    quiz_id     INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    note        VARCHAR(255) NULL,
    status      ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    decided_at  DATETIME NULL,
    decided_by  INT UNSIGNED NULL,
    CONSTRAINT fk_dp_quiz    FOREIGN KEY (quiz_id)    REFERENCES quizzes(id) ON DELETE CASCADE,
    CONSTRAINT fk_dp_user    FOREIGN KEY (user_id)    REFERENCES users(id)   ON DELETE CASCADE,
    CONSTRAINT fk_dp_decider FOREIGN KEY (decided_by) REFERENCES users(id)   ON DELETE SET NULL,
    KEY idx_dp_status (status, created_at)
) ENGINE=InnoDB;

CREATE TABLE daily_quizzes (
    day         DATE PRIMARY KEY,
    quiz_id     INT UNSIGNED NOT NULL,
    chosen_by   INT UNSIGNED NULL,
    proposal_id INT UNSIGNED NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_dq_quiz     FOREIGN KEY (quiz_id)     REFERENCES quizzes(id)         ON DELETE CASCADE,
    CONSTRAINT fk_dq_admin    FOREIGN KEY (chosen_by)   REFERENCES users(id)           ON DELETE SET NULL,
    CONSTRAINT fk_dq_proposal FOREIGN KEY (proposal_id) REFERENCES daily_proposals(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Obavijesti: admin objave (modul obavijesti s CMS-om) ...
-- ---------------------------------------------------------------------
CREATE TABLE announcements (
    id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    author_id    INT UNSIGNED NOT NULL,
    quiz_id      INT UNSIGNED NULL,
    category_id  INT UNSIGNED NULL,
    title        VARCHAR(150) NOT NULL,
    content      MEDIUMTEXT NOT NULL,
    status       ENUM('draft','published') NOT NULL DEFAULT 'draft',
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    published_at DATETIME NULL,
    daily_day    DATE NULL,             -- samo automatska novost "Kviz dana" (najviše jedna, vidi DailyAnnouncement)
    UNIQUE KEY uq_ann_daily (daily_day),
    CONSTRAINT fk_ann_author FOREIGN KEY (author_id) REFERENCES users(id),
    CONSTRAINT fk_ann_quiz   FOREIGN KEY (quiz_id)   REFERENCES quizzes(id) ON DELETE SET NULL,
    CONSTRAINT fk_ann_cat    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
    INDEX idx_ann_status (status, published_at)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- Koje je javne obavijesti (novosti) korisnik vidio: takve se više ne
-- prikazuju u prozorčiću sa zvoncem (na stranici /obavijesti ostaju zauvijek).
-- ---------------------------------------------------------------------
CREATE TABLE announcement_reads (
    user_id         INT UNSIGNED NOT NULL,
    announcement_id INT UNSIGNED NOT NULL,
    read_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, announcement_id),
    CONSTRAINT fk_ar_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_ar_ann  FOREIGN KEY (announcement_id) REFERENCES announcements(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ... i osobne obavijesti korisniku (zahtjev za prijateljstvo, prijatelj objavio kviz)
CREATE TABLE notifications (
    id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id    INT UNSIGNED NOT NULL,
    type       VARCHAR(30) NOT NULL,
    message    VARCHAR(255) NOT NULL,
    link       VARCHAR(255) NULL,
    is_read    TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    KEY idx_notif_user (user_id, is_read, created_at)
) ENGINE=InnoDB;

-- #####################################################################
-- 2. TESTNI PODACI
-- #####################################################################


INSERT INTO roles (id, name, label) VALUES
 (1, 'user',    'Registrirani korisnik'),
 (2, 'creator', 'Kreator (urednik)'),
 (3, 'admin',   'Administrator');

INSERT INTO users (id, username, email, password_hash, role_id, is_active, email_verified_at) VALUES
 (1, 'admin',     'admin@kviz.test',     '$2y$10$AATAypbw6RNsBVE8i2a2PerdVh3Th7LjF4.oskfWZ.DbuQSqeXvDe', 3, 1, NOW()),
 (2, 'kreator',   'kreator@kviz.test',   '$2y$10$AATAypbw6RNsBVE8i2a2PerdVh3Th7LjF4.oskfWZ.DbuQSqeXvDe', 2, 1, NOW()),
 (3, 'korisnik',  'korisnik@kviz.test',  '$2y$10$AATAypbw6RNsBVE8i2a2PerdVh3Th7LjF4.oskfWZ.DbuQSqeXvDe', 1, 1, NOW()),
 (4, 'korisnik2', 'korisnik2@kviz.test', '$2y$10$AATAypbw6RNsBVE8i2a2PerdVh3Th7LjF4.oskfWZ.DbuQSqeXvDe', 1, 1, NOW()),
 (5, 'neaktivan', 'neaktivan@kviz.test', '$2y$10$AATAypbw6RNsBVE8i2a2PerdVh3Th7LjF4.oskfWZ.DbuQSqeXvDe', 1, 0, NOW());

INSERT INTO creator_requests (user_id, status) VALUES (4, 'pending');

INSERT INTO friendships (requester_id, addressee_id, status) VALUES
 (3, 2, 'accepted'),   -- korisnik i kreator su prijatelji
 (4, 3, 'pending');    -- korisnik2 je poslao zahtjev korisniku

INSERT INTO categories (id, name, slug, description) VALUES
 (1, 'Povijest',        'povijest',       'Kvizovi iz svjetske i hrvatske povijesti'),
 (2, 'Geografija',      'geografija',     'Države, gradovi, rijeke i planine'),
 (3, 'Znanost',         'znanost',        'Fizika, kemija, biologija, astronomija'),
 (4, 'Film i glazba',   'film-i-glazba',  'Filmovi, serije i glazba'),
 (5, 'Prazna kategorija','prazna',        'Kategorija bez kvizova (za test brisanja)'),
 (6, 'Sport',                  'sport',                  'Nogomet, košarka, olimpijske igre i poznati sportaši'),
 (7, 'Umjetnost',              'umjetnost',              'Slikarstvo, kiparstvo, arhitektura i umjetnici'),
 (8, 'Književnost',            'knjizevnost',            'Pisci, poznate knjige i književni likovi'),
 (9, 'Tehnologija i računala', 'tehnologija-i-racunala', 'Računala, internet, programiranje i izumi'),
 (10, 'Priroda i životinje',   'priroda-i-zivotinje',    'Biljke, životinje i zaštita prirode'),
 (11, 'Matematika',            'matematika',             'Brojevi, geometrija i logički zadaci'),
 (12, 'Mitologija',            'mitologija',             'Grčki, rimski, nordijski i slavenski bogovi i mitovi'),
 (13, 'Opće znanje',           'opce-znanje',            'Pitanja iz svih područja'),
 (14, 'Video igre',            'video-igre',             'Poznate igre, likovi i povijest video igara');

INSERT INTO quizzes (id, author_id, category_id, title, summary, content, keywords, status, available_from, available_until, time_limit_seconds, published_at) VALUES
 (1, 2, 1, 'Rimsko Carstvo za početnike', 'Tri brza pitanja o antičkom Rimu.',
  '<p>Provjeri znaš li osnove o <strong>Rimskom Carstvu</strong>.</p>', 'rim, carstvo, povijest, antička', 'published', NULL, NULL, NULL, NOW()),
 (2, 2, 2, 'Glavni gradovi Europe', 'Poznaješ li europske prijestolnice?',
  '<p>Kviz s vremenskim ograničenjem od <em>2 minute</em>.</p>', 'gradovi, europa, geografija', 'published', NULL, NULL, 120, NOW()),
 (3, 1, 3, 'Osnove astronomije', 'Planeti, zvijezde i galaksije.',
  '<p>Kratki kviz o svemiru.</p>', 'svemir, planeti, astronomija, znanost', 'published', NULL, NULL, NULL, NOW()),
 (4, 2, 4, 'Filmski klasici', 'Nacrt: još nije objavljen.',
  '<p>Ovaj kviz je nacrt i ne smije biti vidljiv posjetiteljima ni preko API-ja.</p>', 'film, klasici', 'draft', NULL, NULL, NULL, NULL),
 (5, 2, 2, 'Rijeke svijeta (povučen)', 'Povučen iz javnog prikaza.',
  '<p>Povučeni kviz.</p>', 'rijeke', 'withdrawn', NULL, NULL, NULL, NOW());

INSERT INTO questions (id, quiz_id, type, question_text, position, approved) VALUES
 (1, 1, 'single_choice',   'Tko je bio prvi rimski car?', 1, 1),
 (2, 1, 'multiple_choice', 'Koji su od navedenih bili rimski carevi? (više točnih)', 2, 1),
 (3, 1, 'fill_in',         'Kako se zove glavni grad Rimskog Carstva?', 3, 1),
 (4, 2, 'single_choice',   'Koji je glavni grad Hrvatske?', 1, 1),
 (5, 2, 'fill_in',         'Koji je glavni grad Francuske?', 2, 1),
 (6, 2, 'single_choice',   'Koja rijeka prolazi kroz Beč?', 3, 1),
 (7, 3, 'single_choice',   'Koji je planet najbliži Suncu?', 1, 1),
 (8, 3, 'multiple_choice', 'Koji su plinoviti divovi? (više točnih)', 2, 1),
 (9, 3, 'fill_in',         'Kako se zove naša galaksija?', 3, 1),
 (10, 4, 'single_choice',  'Tko je režirao film Kum (1972.)?', 1, 1),
 (11, 4, 'fill_in',        'Koji je glumac tumačio Vita Corleonea? (AI prijedlog, čeka odobrenje)', 2, 0);

INSERT INTO answers (question_id, answer_text, is_correct) VALUES
 (1, 'Augustus', 1), (1, 'Neron', 0), (1, 'Julije Cezar', 0), (1, 'Trajan', 0),
 (2, 'Hadrijan', 1), (2, 'Trajan', 1), (2, 'Hanibal', 0), (2, 'Leonida', 0),
 (3, 'Rim', 1), (3, 'Roma', 1),
 (4, 'Zagreb', 1), (4, 'Split', 0), (4, 'Osijek', 0), (4, 'Rijeka', 0),
 (5, 'Pariz', 1), (5, 'Paris', 1),
 (6, 'Dunav', 1), (6, 'Sava', 0), (6, 'Rajna', 0), (6, 'Visla', 0),
 (7, 'Merkur', 1), (7, 'Venera', 0), (7, 'Mars', 0), (7, 'Zemlja', 0),
 (8, 'Jupiter', 1), (8, 'Saturn', 1), (8, 'Mars', 0), (8, 'Merkur', 0),
 (9, 'Mlijecna staza', 1), (9, 'Mliječna staza', 1),
 (10, 'Francis Ford Coppola', 1), (10, 'Martin Scorsese', 0), (10, 'Steven Spielberg', 0), (10, 'Stanley Kubrick', 0),
 (11, 'Marlon Brando', 1);

INSERT INTO quiz_attempts (quiz_id, user_id, score, total, accuracy, time_taken_seconds, started_at, finished_at) VALUES
 (1, 3, 3, 3, 100.00, 41, NOW() - INTERVAL 10 MINUTE, NOW() - INTERVAL 9 MINUTE),
 (1, 4, 2, 3,  66.67, 55, NOW() - INTERVAL 8 MINUTE,  NOW() - INTERVAL 7 MINUTE),
 (1, 2, 3, 3, 100.00, 30, NOW() - INTERVAL 6 MINUTE,  NOW() - INTERVAL 5 MINUTE),
 (2, 3, 2, 3,  66.67, 70, NOW() - INTERVAL 1 DAY,     NOW() - INTERVAL 1 DAY + INTERVAL 70 SECOND);

INSERT INTO announcements (author_id, quiz_id, category_id, title, content, status, published_at) VALUES
 (1, NULL, NULL, 'Dobrodošli na Kviz platformu!', '<p>Dobrodošli! Rješavajte kvizove, natječite se na rang listama i izazovite prijatelje. Svaki dan na početnoj stranici čeka vas novi <strong>kviz dana</strong>.</p>', 'published', NOW()),
 (1, NULL, NULL, 'Održavanje stranice (nacrt)', '<p>Nacrt obavijesti, ne smije biti javno vidljiv.</p>', 'draft', NULL);

INSERT INTO notifications (user_id, type, message, link) VALUES
 (3, 'friend_request', 'korisnik2 vam je poslao/la zahtjev za prijateljstvo.', '/prijatelji');

-- ---------------------------------------------------------------------
-- Dodatni objavljeni kvizovi (da se vidi straničenje: 6 kvizova po stranici)
-- ---------------------------------------------------------------------
INSERT INTO quizzes (id, author_id, category_id, title, summary, content, keywords, status, published_at) VALUES
 (6,  2, 1, 'Drugi svjetski rat', 'Osnovna pitanja o Drugom svjetskom ratu.', '<p>Provjeri znanje o <strong>1939.-1945.</strong></p>', 'rat, povijest, 1945', 'published', NOW() - INTERVAL 1 DAY),
 (7,  2, 2, 'Rijeke Hrvatske', 'Koliko poznaješ hrvatske rijeke?', '<p>Sava, Drava, Dunav i druge.</p>', 'rijeke, hrvatska, voda', 'published', NOW() - INTERVAL 2 DAY),
 (8,  1, 3, 'Periodni sustav elemenata', 'Kemijski elementi i njihove oznake.', '<p>Kemija za početnike.</p>', 'kemija, elementi, periodni', 'published', NOW() - INTERVAL 3 DAY),
 (9,  2, 4, 'Poznati skladatelji', 'Klasična glazba i njezini majstori.', '<p>Od Bacha do Beethovena.</p>', 'glazba, klasika, skladatelji', 'published', NOW() - INTERVAL 4 DAY),
 (10, 1, 3, 'Ljudsko tijelo', 'Organi i organski sustavi.', '<p>Anatomija na brzinu.</p>', 'tijelo, biologija, organi', 'published', NOW() - INTERVAL 5 DAY);

INSERT INTO questions (id, quiz_id, type, question_text, position, approved) VALUES
 (12, 6,  'single_choice', 'Koje je godine završio Drugi svjetski rat u Europi?', 1, 1),
 (13, 7,  'single_choice', 'Koja je najduža rijeka u Hrvatskoj?', 1, 1),
 (14, 8,  'fill_in',       'Koja je kemijska oznaka zlata?', 1, 1),
 (15, 9,  'single_choice', 'Tko je skladao Četvrtu simfoniju u e-molu, op. 98?', 1, 1),
 (16, 10, 'single_choice', 'Koji je najveći organ u ljudskom tijelu?', 1, 1);

INSERT INTO answers (question_id, answer_text, is_correct) VALUES
 (12, '1945.', 1), (12, '1944.', 0), (12, '1946.', 0),
 (13, 'Sava', 1), (13, 'Drava', 0), (13, 'Kupa', 0),
 (14, 'Au', 1),
 (15, 'Brahms', 1), (15, 'Mozart', 0), (15, 'Chopin', 0),
 (16, 'Koža', 1), (16, 'Jetra', 0), (16, 'Pluća', 0);

-- ---------------------------------------------------------------------
-- Dodatne objavljene obavijesti (da se vidi straničenje: 5 obavijesti po stranici)
-- ---------------------------------------------------------------------
INSERT INTO announcements (author_id, quiz_id, category_id, title, content, status, published_at) VALUES
 (1, 2,    2,    'Novi kviz s vremenskim ograničenjem', '<p>Kviz <strong>Glavni gradovi Europe</strong> rješava se za 2 minute. Tko će biti najbrži?</p>', 'published', NOW() - INTERVAL 1 DAY),
 (1, NULL, NULL, 'Postani kreator', '<p>Želiš izrađivati vlastite kvizove? Na stranici profila pošalji zahtjev za ulogu kreatora, a administrator će ga pregledati.</p>', 'published', NOW() - INTERVAL 2 DAY),
 (1, 3,    3,    'Tjedan astronomije', '<p>Ovaj tjedan izdvajamo kvizove iz <em>astronomije</em>.</p>', 'published', NOW() - INTERVAL 3 DAY),
 (1, NULL, NULL, 'Uvoz pitanja iz Open Trivia DB', '<p>Kreatori sada mogu uvesti gotova pitanja iz vanjskog servisa Open Trivia DB i odobriti ih prije objave.</p>', 'published', NOW() - INTERVAL 4 DAY),
 (1, NULL, NULL, 'Rang liste', '<p>Uz svaki kviz prikazuje se rang lista najboljih rezultata (točnost, pa vrijeme).</p>', 'published', NOW() - INTERVAL 5 DAY),
 (1, 6,    1,    'Novo iz povijesti: Drugi svjetski rat', '<p>Objavljen je kviz o <strong>Drugom svjetskom ratu</strong>. Provjeri koliko znaš o razdoblju 1939.-1945.</p>', 'published', NOW() - INTERVAL 6 DAY),
 (1, 7,    2,    'Kviz o rijekama Hrvatske', '<p>Sava, Drava, Kupa... Novi kviz iz geografije te čeka.</p>', 'published', NOW() - INTERVAL 7 DAY),
 (1, 9,    4,    'Glazbeni tjedan', '<p>Ovaj tjedan u fokusu su <em>klasični skladatelji</em>. Riješi kviz i usporedi se s ostalima.</p>', 'published', NOW() - INTERVAL 8 DAY);

-- ---------------------------------------------------------------------
-- Demo podaci za statistiku, ocjene i izazove
-- ---------------------------------------------------------------------
INSERT INTO quiz_attempts (quiz_id, user_id, score, total, accuracy, time_taken_seconds, started_at, finished_at) VALUES
 (3,  3, 3, 3, 100.00, 35, NOW() - INTERVAL 2 DAY,  NOW() - INTERVAL 2 DAY),
 (3,  4, 2, 3,  66.67, 48, NOW() - INTERVAL 2 DAY,  NOW() - INTERVAL 2 DAY),
 (6,  3, 1, 1, 100.00, 12, NOW() - INTERVAL 3 DAY,  NOW() - INTERVAL 3 DAY),
 (7,  4, 0, 1,   0.00, 20, NOW() - INTERVAL 4 DAY,  NOW() - INTERVAL 4 DAY),
 (7,  3, 1, 1, 100.00,  9, NOW() - INTERVAL 4 DAY,  NOW() - INTERVAL 4 DAY),
 (8,  3, 1, 1, 100.00, 15, NOW() - INTERVAL 5 DAY,  NOW() - INTERVAL 5 DAY),
 (9,  4, 1, 1, 100.00, 18, NOW() - INTERVAL 6 DAY,  NOW() - INTERVAL 6 DAY),
 (10, 3, 0, 1,   0.00, 25, NOW() - INTERVAL 7 DAY,  NOW() - INTERVAL 7 DAY),
 (10, 4, 1, 1, 100.00, 11, NOW() - INTERVAL 7 DAY,  NOW() - INTERVAL 7 DAY),
 (2,  4, 1, 3,  33.33, 95, NOW() - INTERVAL 9 DAY,  NOW() - INTERVAL 9 DAY),
 (1,  4, 3, 3, 100.00, 62, NOW() - INTERVAL 10 DAY, NOW() - INTERVAL 10 DAY),
 (6,  4, 0, 1,   0.00, 14, NOW() - INTERVAL 12 DAY, NOW() - INTERVAL 12 DAY),
 (2,  2, 3, 3, 100.00, 50, NOW() - INTERVAL 1 DAY,  NOW() - INTERVAL 1 DAY);

INSERT INTO quiz_ratings (quiz_id, user_id, rating, comment) VALUES
 (1, 3, 5, 'Odličan kviz za početak, pitanja su jasna.'),
 (1, 4, 4, 'Dobar, ali moglo bi biti više pitanja.'),
 (2, 3, 3, 'Vremensko ograničenje je prestrogo!'),
 (2, 4, 4, NULL),
 (3, 3, 5, 'Planeti su mi omiljena tema.'),
 (3, 4, 4, 'Zanimljivo.'),
 (7, 3, 5, NULL),
 (10, 4, 2, 'Prelagano.');

-- Završeni izazov: kreator je izazvao korisnika na kviz 1 (oba 3/3, kreator brži) i otvoreni izazov korisnika kreatoru na kviz 2
INSERT INTO challenges (quiz_id, challenger_id, challenged_id, challenger_attempt_id, challenged_attempt_id, status, created_at, completed_at)
SELECT 1, 2, 3,
       (SELECT id FROM quiz_attempts WHERE quiz_id = 1 AND user_id = 2 ORDER BY id LIMIT 1),
       (SELECT id FROM quiz_attempts WHERE quiz_id = 1 AND user_id = 3 ORDER BY id LIMIT 1),
       'completed', NOW() - INTERVAL 20 MINUTE, NOW() - INTERVAL 9 MINUTE;
INSERT INTO challenges (quiz_id, challenger_id, challenged_id, challenger_attempt_id, status)
SELECT 3, 3, 2, (SELECT id FROM quiz_attempts WHERE quiz_id = 3 AND user_id = 3 ORDER BY id LIMIT 1), 'pending';

-- Kviz dana: admin je za danas postavio kviz 1, a kreator je predložio kviz 2 (čeka odluku)
INSERT INTO daily_quizzes (day, quiz_id, chosen_by) VALUES (CURDATE(), 1, 1);
INSERT INTO daily_proposals (quiz_id, user_id, note) VALUES
 (2, 2, 'Kviz s vremenskim ograničenjem, bio bi dobar izazov za vikend.');

-- ---------------------------------------------------------------------
-- Dodatni korisnici i prijateljstva (za isprobavanje prihvaćanja, odbijanja,
-- povlačenja i uklanjanja). Svi imaju lozinku Test1234!
-- Skripta je sigurna za ponovno pokretanje (INSERT IGNORE / NOT EXISTS).
-- ---------------------------------------------------------------------
INSERT IGNORE INTO users (username, email, password_hash, role_id, is_active, email_verified_at) VALUES
 ('ana',      'ana@kviz.test',      '$2y$10$AATAypbw6RNsBVE8i2a2PerdVh3Th7LjF4.oskfWZ.DbuQSqeXvDe', 2, 1, NOW()),
 ('ivan',     'ivan@kviz.test',     '$2y$10$AATAypbw6RNsBVE8i2a2PerdVh3Th7LjF4.oskfWZ.DbuQSqeXvDe', 1, 1, NOW()),
 ('petra',    'petra@kviz.test',    '$2y$10$AATAypbw6RNsBVE8i2a2PerdVh3Th7LjF4.oskfWZ.DbuQSqeXvDe', 1, 1, NOW()),
 ('luka',     'luka@kviz.test',     '$2y$10$AATAypbw6RNsBVE8i2a2PerdVh3Th7LjF4.oskfWZ.DbuQSqeXvDe', 2, 1, NOW()),
 ('maja',     'maja@kviz.test',     '$2y$10$AATAypbw6RNsBVE8i2a2PerdVh3Th7LjF4.oskfWZ.DbuQSqeXvDe', 1, 1, NOW()),
 ('tomislav', 'tomislav@kviz.test', '$2y$10$AATAypbw6RNsBVE8i2a2PerdVh3Th7LjF4.oskfWZ.DbuQSqeXvDe', 1, 1, NOW()),
 ('ema',      'ema@kviz.test',      '$2y$10$AATAypbw6RNsBVE8i2a2PerdVh3Th7LjF4.oskfWZ.DbuQSqeXvDe', 1, 1, NOW()),
 ('filip',    'filip@kviz.test',    '$2y$10$AATAypbw6RNsBVE8i2a2PerdVh3Th7LjF4.oskfWZ.DbuQSqeXvDe', 1, 1, NOW());

-- (pošiljatelj, primatelj, status, prije koliko sati)
INSERT IGNORE INTO friendships (requester_id, addressee_id, status, created_at)
SELECT r.id, a.id, p.status, NOW() - INTERVAL p.h HOUR
FROM (
              SELECT 'ana' AS req, 'korisnik' AS adr, 'accepted' AS status, 120 AS h   -- korisnik: 4 prijatelja (+ kreator)
    UNION ALL SELECT 'korisnik', 'ivan',      'accepted', 96
    UNION ALL SELECT 'petra',    'korisnik',  'accepted', 50
    UNION ALL SELECT 'luka',     'korisnik',  'pending',  3            -- korisnik: primljeni zahtjevi
    UNION ALL SELECT 'maja',     'korisnik',  'pending',  20
    UNION ALL SELECT 'tomislav', 'korisnik',  'pending',  30
    UNION ALL SELECT 'korisnik', 'ema',       'pending',  10           -- korisnik: poslani zahtjevi
    UNION ALL SELECT 'korisnik', 'filip',     'pending',  44
    UNION ALL SELECT 'ana',      'ivan',      'accepted', 200          -- veze među ostalima
    UNION ALL SELECT 'petra',    'maja',      'accepted', 150
    UNION ALL SELECT 'filip',    'ana',       'accepted', 80
    UNION ALL SELECT 'tomislav', 'ivan',      'accepted', 60
    UNION ALL SELECT 'kreator',  'ana',       'accepted', 140
    UNION ALL SELECT 'luka',     'ema',       'pending',  5
    UNION ALL SELECT 'maja',     'kreator',   'pending',  7
    UNION ALL SELECT 'filip',    'korisnik2', 'pending',  12
) AS p
JOIN users r ON r.username = p.req
JOIN users a ON a.username = p.adr;

-- Obavijesti koje bi aplikacija poslala za gornje zahtjeve: primatelj zahtjeva na čekanju
-- dobiva "poslao vam je zahtjev", a pošiljatelj prihvaćenog "prihvatio je vaš zahtjev".
INSERT INTO notifications (user_id, type, message, link, is_read, created_at)
SELECT f.addressee_id, 'friend_request', CONCAT(r.username, ' vam je poslao/la zahtjev za prijateljstvo.'), '/prijatelji', 0, f.created_at
FROM friendships f JOIN users r ON r.id = f.requester_id
WHERE f.status = 'pending'
  AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.user_id = f.addressee_id AND n.type = 'friend_request'
                  AND n.message = CONCAT(r.username, ' vam je poslao/la zahtjev za prijateljstvo.'));

INSERT INTO notifications (user_id, type, message, link, is_read, created_at)
SELECT f.requester_id, 'friend_accepted', CONCAT(a.username, ' je prihvatio/la vaš zahtjev za prijateljstvo.'), '/prijatelji', 1, f.created_at + INTERVAL 1 HOUR
FROM friendships f JOIN users a ON a.id = f.addressee_id
WHERE f.status = 'accepted'
  AND NOT EXISTS (SELECT 1 FROM notifications n WHERE n.user_id = f.requester_id AND n.type = 'friend_accepted'
                  AND n.message = CONCAT(a.username, ' je prihvatio/la vaš zahtjev za prijateljstvo.'));
