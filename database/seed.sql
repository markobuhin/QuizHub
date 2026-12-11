-- =====================================================================
-- Testni podaci (pokreni nakon schema.sql). Nema stvarnih osobnih podataka.
-- Svi testni racuni imaju lozinku:  Test1234!
--   admin@kviz.test      administrator
--   kreator@kviz.test    kreator (urednik)
--   korisnik@kviz.test   registrirani korisnik
--   korisnik2@kviz.test  registrirani korisnik
--   neaktivan@kviz.test  deaktiviran racun (prijava mora biti odbijena)
-- =====================================================================
USE quiz_app;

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
 (2, 'Geografija',      'geografija',     'Drzave, gradovi, rijeke i planine'),
 (3, 'Znanost',         'znanost',        'Fizika, kemija, biologija, astronomija'),
 (4, 'Film i glazba',   'film-i-glazba',  'Filmovi, serije i glazba'),
 (5, 'Prazna kategorija','prazna',        'Kategorija bez kvizova (za test brisanja)');

INSERT INTO quizzes (id, author_id, category_id, title, summary, content, keywords, status, available_from, available_until, time_limit_seconds, published_at) VALUES
 (1, 2, 1, 'Rimsko Carstvo za pocetnike', 'Tri brza pitanja o antickom Rimu.',
  '<p>Provjeri znas li osnove o <strong>Rimskom Carstvu</strong>.</p>', 'rim, carstvo, povijest, anticka', 'published', NULL, NULL, NULL, NOW()),
 (2, 2, 2, 'Glavni gradovi Europe', 'Poznajes li europske prijestolnice?',
  '<p>Kviz s vremenskim ogranicenjem od <em>2 minute</em>.</p>', 'gradovi, europa, geografija', 'published', NULL, NULL, 120, NOW()),
 (3, 1, 3, 'Osnove astronomije', 'Planeti, zvijezde i galaksije.',
  '<p>Kratki kviz o svemiru.</p>', 'svemir, planeti, astronomija, znanost', 'published', NULL, NULL, NULL, NOW()),
 (4, 2, 4, 'Filmski klasici', 'Nacrt: jos nije objavljen.',
  '<p>Ovaj kviz je nacrt i ne smije biti vidljiv posjetiteljima ni preko API-ja.</p>', 'film, klasici', 'draft', NULL, NULL, NULL, NULL),
 (5, 2, 2, 'Rijeke svijeta (povucen)', 'Povucen iz javnog prikaza.',
  '<p>Povuceni kviz.</p>', 'rijeke', 'withdrawn', NULL, NULL, NULL, NOW());

INSERT INTO questions (id, quiz_id, type, question_text, position, approved) VALUES
 (1, 1, 'single_choice',   'Tko je bio prvi rimski car?', 1, 1),
 (2, 1, 'multiple_choice', 'Koji su od navedenih bili rimski carevi? (vise tocnih)', 2, 1),
 (3, 1, 'fill_in',         'Kako se zove glavni grad Rimskog Carstva?', 3, 1),
 (4, 2, 'single_choice',   'Koji je glavni grad Hrvatske?', 1, 1),
 (5, 2, 'fill_in',         'Koji je glavni grad Francuske?', 2, 1),
 (6, 2, 'single_choice',   'Koja rijeka prolazi kroz Becs?', 3, 1),
 (7, 3, 'single_choice',   'Koji je planet najbliz Suncu?', 1, 1),
 (8, 3, 'multiple_choice', 'Koji su plinoviti divovi? (vise tocnih)', 2, 1),
 (9, 3, 'fill_in',         'Kako se zove nasa galaksija?', 3, 1),
 (10, 4, 'single_choice',  'Tko je rezirao film Kum (1972.)?', 1, 1),
 (11, 4, 'fill_in',        'Koji je glumac tumacio Vita Corleonea? (AI prijedlog, ceka odobrenje)', 2, 0);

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
 (1, 1, 1, 'Dobrodosli na Kviz platformu!', '<p>Danasnji <strong>kviz dana</strong> je spreman. Sretno!</p>', 'published', NOW()),
 (1, NULL, NULL, 'Odrzavanje stranice (nacrt)', '<p>Nacrt obavijesti, ne smije biti javno vidljiv.</p>', 'draft', NULL);

INSERT INTO notifications (user_id, type, message, link) VALUES
 (3, 'friend_request', 'korisnik2 vam je poslao zahtjev za prijateljstvo.', '/prijatelji');

-- ---------------------------------------------------------------------
-- Dodatni objavljeni kvizovi (da se vidi straničenje: 6 kvizova po stranici)
-- ---------------------------------------------------------------------
INSERT INTO quizzes (id, author_id, category_id, title, summary, content, keywords, status, published_at) VALUES
 (6,  2, 1, 'Drugi svjetski rat', 'Osnovna pitanja o Drugom svjetskom ratu.', '<p>Provjeri znanje o <strong>1939.-1945.</strong></p>', 'rat, povijest, 1945', 'published', NOW() - INTERVAL 1 DAY),
 (7,  2, 2, 'Rijeke Hrvatske', 'Koliko poznajes hrvatske rijeke?', '<p>Sava, Drava, Dunav i druge.</p>', 'rijeke, hrvatska, voda', 'published', NOW() - INTERVAL 2 DAY),
 (8,  1, 3, 'Periodni sustav elemenata', 'Kemijski elementi i njihove oznake.', '<p>Kemija za pocetnike.</p>', 'kemija, elementi, periodni', 'published', NOW() - INTERVAL 3 DAY),
 (9,  2, 4, 'Poznati skladatelji', 'Klasicna glazba i njeni majstori.', '<p>Od Bacha do Beethovena.</p>', 'glazba, klasika, skladatelji', 'published', NOW() - INTERVAL 4 DAY),
 (10, 1, 3, 'Ljudsko tijelo', 'Organi i organski sustavi.', '<p>Anatomija na brzinu.</p>', 'tijelo, biologija, organi', 'published', NOW() - INTERVAL 5 DAY);

INSERT INTO questions (id, quiz_id, type, question_text, position, approved) VALUES
 (12, 6,  'single_choice', 'Koje je godine zavrsio Drugi svjetski rat u Europi?', 1, 1),
 (13, 7,  'single_choice', 'Koja je najduza rijeka u Hrvatskoj?', 1, 1),
 (14, 8,  'fill_in',       'Koja je kemijska oznaka zlata?', 1, 1),
 (15, 9,  'single_choice', 'Tko je skladao Cetvrtu simfoniju u e-molu, op. 98?', 1, 1),
 (16, 10, 'single_choice', 'Koji je najveci organ u ljudskom tijelu?', 1, 1);

INSERT INTO answers (question_id, answer_text, is_correct) VALUES
 (12, '1945.', 1), (12, '1944.', 0), (12, '1946.', 0),
 (13, 'Sava', 1), (13, 'Drava', 0), (13, 'Kupa', 0),
 (14, 'Au', 1),
 (15, 'Brahms', 1), (15, 'Mozart', 0), (15, 'Chopin', 0),
 (16, 'Koza', 1), (16, 'Jetra', 0), (16, 'Pluca', 0);

-- ---------------------------------------------------------------------
-- Dodatne objavljene obavijesti (da se vidi straničenje: 5 obavijesti po stranici)
-- ---------------------------------------------------------------------
INSERT INTO announcements (author_id, quiz_id, category_id, title, content, status, published_at) VALUES
 (1, 2,    2,    'Novi kviz s vremenskim ogranicenjem', '<p>Kviz <strong>Glavni gradovi Europe</strong> rjesava se za 2 minute. Tko ce biti najbrzi?</p>', 'published', NOW() - INTERVAL 1 DAY),
 (1, NULL, NULL, 'Postani kreator', '<p>Zelis izradivati vlastite kvizove? Na stranici profila posalji zahtjev za ulogu kreatora, a administrator ce ga pregledati.</p>', 'published', NOW() - INTERVAL 2 DAY),
 (1, 3,    3,    'Tjedan astronomije', '<p>Ovaj tjedan izdvajamo kvizove iz <em>astronomije</em>.</p>', 'published', NOW() - INTERVAL 3 DAY),
 (1, NULL, NULL, 'Uvoz pitanja iz Open Trivia DB', '<p>Kreatori sada mogu uvesti gotova pitanja iz vanjskog servisa Open Trivia DB i odobriti ih prije objave.</p>', 'published', NOW() - INTERVAL 4 DAY),
 (1, NULL, NULL, 'Rang liste', '<p>Uz svaki kviz prikazuje se rang lista najboljih rezultata (tocnost, pa vrijeme).</p>', 'published', NOW() - INTERVAL 5 DAY),
 (1, 6,    1,    'Novo iz povijesti: Drugi svjetski rat', '<p>Objavljen je kviz o <strong>Drugom svjetskom ratu</strong>. Provjeri koliko znas o razdoblju 1939.-1945.</p>', 'published', NOW() - INTERVAL 6 DAY),
 (1, 7,    2,    'Kviz o rijekama Hrvatske', '<p>Sava, Drava, Kupa... Novi kviz iz geografije te ceka.</p>', 'published', NOW() - INTERVAL 7 DAY),
 (1, 9,    4,    'Glazbeni tjedan', '<p>Ovaj tjedan u fokusu su <em>klasicni skladatelji</em>. Rijesi kviz i usporedi se s ostalima.</p>', 'published', NOW() - INTERVAL 8 DAY);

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
 (1, 3, 5, 'Odlican kviz za pocetak, pitanja su jasna.'),
 (1, 4, 4, 'Dobar, ali moglo bi biti vise pitanja.'),
 (2, 3, 3, 'Vremensko ogranicenje je prestrogo!'),
 (2, 4, 4, NULL),
 (3, 3, 5, 'Planeti su mi omiljena tema.'),
 (3, 4, 4, 'Zanimljivo.'),
 (7, 3, 5, NULL),
 (10, 4, 2, 'Prelagano.');

-- Zavrseni izazov: kreator je izazvao korisnika na kviz 1 (oba 3/3, kreator brzi) i otvoreni izazov korisnika kreatoru na kviz 2
INSERT INTO challenges (quiz_id, challenger_id, challenged_id, challenger_attempt_id, challenged_attempt_id, status, created_at, completed_at)
SELECT 1, 2, 3,
       (SELECT id FROM quiz_attempts WHERE quiz_id = 1 AND user_id = 2 ORDER BY id LIMIT 1),
       (SELECT id FROM quiz_attempts WHERE quiz_id = 1 AND user_id = 3 ORDER BY id LIMIT 1),
       'completed', NOW() - INTERVAL 20 MINUTE, NOW() - INTERVAL 9 MINUTE;
INSERT INTO challenges (quiz_id, challenger_id, challenged_id, challenger_attempt_id, status)
SELECT 3, 3, 2, (SELECT id FROM quiz_attempts WHERE quiz_id = 3 AND user_id = 3 ORDER BY id LIMIT 1), 'pending';

-- Kviz dana: admin je za danas postavio kviz 1, a kreator je predlozio kviz 2 (ceka odluku)
INSERT INTO daily_quizzes (day, quiz_id, chosen_by) VALUES (CURDATE(), 1, 1);
INSERT INTO daily_proposals (quiz_id, user_id, note) VALUES
 (2, 2, 'Kviz s vremenskim ogranicenjem, bio bi dobar izazov za vikend.');
