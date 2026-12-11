# Integracija vanjskog servisa: Open Trivia DB

| | |
|---|---|
| Servis | [Open Trivia DB](https://opentdb.com/api_config.php) |
| Namjena u aplikaciji | Kreator na stranici kviza (**Uvezi iz Open Trivia DB**) dohvaća gotova pitanja s ponuđenim odgovorima |
| Format | JSON |
| Ključ | nije potreban (nema tajni koje bi mogle procuriti) |
| Ograničenja servisa | 1 zahtjev u 5 sekundi po IP adresi, najviše 50 pitanja po zahtjevu; pitanja su na engleskom |
| Kod | `src/Services/OpenTriviaClient.php`, `src/Controllers/TriviaImportController.php` |

## Tok podataka

1. Kreator odabere broj pitanja (1–20), kategoriju servisa i težinu. Poslužitelj provjerava unos.
2. `OpenTriviaClient` šalje `GET https://opentdb.com/api.php?amount=5&category=9&difficulty=easy&encode=url3986`
   uz vremensko ograničenje (`TRIVIA_TIMEOUT`, zadano 8 s).
3. Odgovor se dekodira i provjerava: postoje li `response_code` i `results`, te ima li svako pitanje
   `type`, `question`, `correct_answer` i `incorrect_answers`. Pitanja bez potrebnih polja se preskaču.
4. Pitanja se pretvaraju u oblik aplikacije: *multiple* postaje pitanje s jednim točnim odgovorom
   (odgovori se miješaju), a *boolean* postaje „Točno”/„Netočno”.
5. Sva pitanja se spremaju u **jednoj transakciji** kao **neodobrena** (`approved = 0`).
   Duplikati se preskaču. Kreator ih pregledava, po želji prevodi i odobrava. Tek tada se kviz može objaviti.

Popis kategorija (`/api_category.php`) sprema se u `storage/cache/opentdb_categories.json` na 24 sata.
Uz padajući izbornik prikazuje se **vrijeme posljednjeg uspješnog dohvaćanja**.

## Obrada situacija

| Situacija | Ponašanje |
|---|---|
| Servis uspješno vraća podatke | pitanja se uvoze; poruka „Uvezeno pitanja: N … Pregledajte ih i odobrite prije objave.” |
| Servis ne odgovara (timeout) | poruka „Vanjski servis ne odgovara (isteklo je vrijeme čekanja)”, HTTP 502, zapis u `storage/logs/app.log` |
| Mrežna greška ili HTTP 4xx/5xx | poruka „Vanjski servis trenutno nije dostupan” ili „… vratio je pogrešku (HTTP 503)” |
| Neispravan JSON ili neočekivana struktura | poruka „Servis je vratio odgovor neočekivane strukture” |
| `response_code` 1 (nema dovoljno pitanja) | poruka s prijedlogom da se smanji broj pitanja ili promijeni kategorija |
| `response_code` 5 ili HTTP 429 | poruka da treba pričekati |
| Ponovljeni zahtjev unutar 5 s | aplikacija **ne šalje** zahtjev i javlja koliko još treba pričekati |
| Popis kategorija nedostupan | koristi se zadnja spremljena verzija uz napomenu; ako je nema, uvoz radi bez odabira kategorije |

## Demonstracija kvara (testni odgovori)

U `.env` postavite `TRIVIA_MOCK` pa otvorite stranicu za uvoz. Stranica tada jasno prikazuje oznaku **„Testni način”**.

| `TRIVIA_MOCK=` | Simulira |
|---|---|
| `timeout` | servis ne odgovara |
| `error` | servis vraća HTTP 503 |
| `invalid` | servis vraća JSON bez očekivanih polja |
| *(prazno)* | normalan rad |

Za stvarni timeout možete postaviti `TRIVIA_BASE_URL=https://10.255.255.1` i `TRIVIA_TIMEOUT=2`.
