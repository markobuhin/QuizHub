-- =====================================================================
-- Shema baze: Kviz platforma (MySQL / MariaDB, XAMPP)
-- Import: phpMyAdmin -> Import -> odaberi ovu datoteku (pa zatim seed.sql)
-- Skriptu je sigurno pokrenuti vise puta: brise i ponovno stvara tablice.
-- =====================================================================
CREATE DATABASE IF NOT EXISTS quiz_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE quiz_app;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS daily_quizzes, daily_proposals, challenges, quiz_ratings, attempt_answers, quiz_attempts, answers, questions, notifications,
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
    CONSTRAINT fk_ann_author FOREIGN KEY (author_id) REFERENCES users(id),
    CONSTRAINT fk_ann_quiz   FOREIGN KEY (quiz_id)   REFERENCES quizzes(id) ON DELETE SET NULL,
    CONSTRAINT fk_ann_cat    FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
    INDEX idx_ann_status (status, published_at)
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
