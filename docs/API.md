# Dokumentacija vlastitog API-ja

Osnovna adresa: `http://localhost/QuizHub/public/api/v1` (u primjerima skraćeno kao `{BASE}`).

**Interaktivna dokumentacija:** `http://localhost/QuizHub/public/api/docs` (Swagger UI). Tamo se svaka krajnja točka
može isprobati iz preglednika: *Try it out* → *Execute*. Za zaštićene radnje kliknite **Authorize** i zalijepite token s profila.
Specifikacija je u formatu OpenAPI 3.1 (`docs/openapi.json`), a poslužuje se na `{BASE}/openapi.json`. Pri posluživanju se
u nju umeću točna adresa poslužitelja i JSON Scheme iz `docs/schemas/`, pa dokumentacija i validacija koriste iste sheme.
Test `tests/run.php` provjerava da je svaka ruta `/api/v1` iz `public/index.php` dokumentirana u specifikaciji.

## Opća pravila

| | |
|---|---|
| Format | JSON (zadano). XML uz `?format=xml` ili zaglavlje `Accept: application/xml`. |
| Content-Type odgovora | `application/json; charset=utf-8` ili `application/xml; charset=utf-8` |
| Tijelo zahtjeva | samo JSON, uz `Content-Type: application/json` (najviše 1 MB) |
| Autentifikacija | `Authorization: Bearer <token>`. Token izrađuje kreator ili administrator na stranici **Moj profil → API tokeni**. U bazi se čuva samo SHA-256 hash tokena. |
| Javni pristup | `GET` krajnje točke rade bez tokena i vraćaju **samo objavljene** kvizove. |
| Datumi | ISO 8601, npr. `2026-12-10T14:00:00+01:00` |
| Validacija | tijela `POST` i `PATCH` zahtjeva provjeravaju se prema JSON Schemi u `docs/schemas/` |

### Struktura odgovora

Uspjeh:
```json
{ "data": { ... }, "meta": { ... } }
```
`meta` postoji samo kod popisa (straničenje).

Pogreška (uvijek ista struktura):
```json
{
  "error": {
    "status": 400,
    "message": "Podaci nisu ispravni.",
    "details": { "title": "title mora imati najmanje 3 znakova." }
  }
}
```
`details` postoji samo kad se pogreška odnosi na pojedina polja.

### Statusni kodovi

| Kod | Značenje u ovom API-ju |
|---|---|
| 200 | Uspješan dohvat ili izmjena |
| 201 | Zapis je stvoren (zaglavlje `Location` sadrži adresu novog zapisa) |
| 204 | Zapis je obrisan (odgovor nema tijelo) |
| 400 | Neispravan JSON, neispravni podaci (JSON Schema) ili neispravan parametar upita |
| 401 | Token nedostaje, neispravan je ili je račun deaktiviran |
| 403 | Token je ispravan, ali korisnik nema ovlast (npr. uloga *korisnik* ili tuđi kviz) |
| 404 | Zapis ne postoji ili nije objavljen (neobjavljeni kvizovi se ne otkrivaju) |
| 405 | Metoda nije dopuštena za tu putanju |
| 413 | Tijelo zahtjeva je preveliko |
| 415 | Tijelo zahtjeva nije `application/json` |
| 500 | Pogreška na poslužitelju (bez tehničkih detalja; detalji su u `storage/logs/app.log`) |

---

## GET /kvizovi

Popis objavljenih kvizova sa straničenjem i filtriranjem.

**Ovlasti:** javno

| Parametar | Tip | Opis |
|---|---|---|
| `page` | int ≥ 1 | stranica (zadano 1) |
| `per_page` | int 1–50 | broj zapisa po stranici (zadano 10) |
| `kategorija` | int | ID kategorije |
| `q` | string | pretraga po naslovu, sažetku, ključnim riječima, sadržaju i nazivu kategorije |
| `sort` | `najnoviji` \| `ocjena` \| `popularni` | redoslijed (zadano `najnoviji`); `ocjena` = prosječna ocjena, `popularni` = broj rješavanja |
| `format` | `json` \| `xml` | format odgovora |

```bash
curl "{BASE}/kvizovi?kategorija=1&per_page=2"
```
```json
{
  "data": [
    {
      "id": 1,
      "title": "Rimsko Carstvo za početnike",
      "summary": "Tri brza pitanja o antickom Rimu.",
      "category": { "id": 1, "name": "Povijest" },
      "author": "kreator",
      "image_url": null,
      "question_count": 3,
      "rating": { "average": 4.5, "count": 2 },
      "attempt_count": 5,
      "is_daily": true,
      "friends_only": false,
      "published_at": "2026-12-10T20:19:35+01:00",
      "url": "http://localhost/QuizHub/public/kvizovi/1"
    }
  ],
  "meta": { "page": 1, "per_page": 2, "total": 2, "pages": 1, "sort": "najnoviji" }
}
```
`is_daily` je `true` za današnji kviz dana (ručno postavljen ili automatski izabran). `friends_only` je `true` za kviz vidljiv samo prijateljima autora: takav kviz API vraća samo uz token autora, njegova prijatelja ili administratora, a svima ostalima je 404 kao da ne postoji.

**Pogreške:** `400` ako je `page`, `per_page`, `kategorija` ili `sort` neispravan.

## GET /kvizovi/{id}

Detalj objavljenog kviza s pitanjima i ponuđenim odgovorima. **Točni odgovori se nikad ne šalju.**
Kod pitanja s nadopunjavanjem `options` je prazan.

**Ovlasti:** javno za objavljene kvizove. Autor ili administrator s tokenom vidi i svoj nacrt.

```bash
curl "{BASE}/kvizovi/1"
```
```json
{
  "data": {
    "id": 1,
    "title": "Rimsko Carstvo za početnike",
    "summary": "Tri brza pitanja o antickom Rimu.",
    "content": "<p>Provjeri znas li osnove o <strong>Rimskom Carstvu</strong>.</p>",
    "keywords": "rim, carstvo, povijest, anticka",
    "status": "published",
    "category": { "id": 1, "name": "Povijest" },
    "author": "kreator",
    "image_url": null,
    "time_limit_seconds": null,
    "single_attempt": false,
    "friends_only": false,
    "available_from": null,
    "available_until": null,
    "created_at": "2026-12-10T20:19:35+01:00",
    "updated_at": "2026-12-10T20:19:35+01:00",
    "published_at": "2026-12-10T20:19:35+01:00",
    "question_count": 3,
    "questions": [
      { "id": 1, "type": "single_choice", "text": "Tko je bio prvi rimski car?",
        "options": [ { "id": 1, "text": "Augustus" }, { "id": 2, "text": "Neron" } ] },
      { "id": 3, "type": "fill_in", "text": "Kako se zove glavni grad Rimskog Carstva?", "options": [] }
    ],
    "url": "http://localhost/QuizHub/public/kvizovi/1"
  }
}
```
**Pogreške:** `404` ako kviz ne postoji ili nije objavljen.

## GET /kvizovi/{id}/rang-lista

Najbolji rezultat svakog korisnika (veća točnost, pa kraće vrijeme), najviše 10 redaka.

**Ovlasti:** javno (za objavljene kvizove)

```json
{ "data": [ { "rank": 1, "username": "kreator", "score": 3, "total": 3, "accuracy": 100, "time_taken_seconds": 30 } ] }
```

## POST /kvizovi

Stvara novi kviz. Kviz se **uvijek sprema kao nacrt**. Pitanja se dodaju u CMS-u ili uvozom iz Open Trivia DB.

**Ovlasti:** token kreatora ili administratora
**Shema:** [`schemas/quiz-create.schema.json`](schemas/quiz-create.schema.json)

| Polje | Tip | Obavezno | Pravila |
|---|---|---|---|
| `title` | string | da | 3–150 znakova |
| `summary` | string | da | 10–300 znakova |
| `category_id` | integer | da | postojeća kategorija |
| `content` | string \| null | ne | HTML, sanitizira se na poslužitelju |
| `keywords` | string \| null | ne | najviše 255 znakova |
| `time_limit_seconds` | integer \| null | ne | 60–10800 |

Ostala polja nisu dopuštena (npr. `author_id` ili `status`), pa ih klijent ne može podmetnuti.

```bash
curl -X POST "{BASE}/kvizovi" \
  -H "Authorization: Bearer qh_..." \
  -H "Content-Type: application/json" \
  --data @docs/examples/quiz-valid.json
```
Odgovor: `201 Created` + zaglavlje `Location: /api/v1/kvizovi/12`, tijelo kao kod `GET /kvizovi/{id}` (`status: "draft"`).

Primjer nevaljanog zahtjeva ([`examples/quiz-invalid.json`](examples/quiz-invalid.json)) daje `400`:
```json
{
  "error": {
    "status": 400,
    "message": "Podaci nisu ispravni.",
    "details": {
      "summary": "Polje summary je obavezno.",
      "title": "title mora imati najmanje 3 znakova.",
      "category_id": "category_id mora biti tipa: integer.",
      "time_limit_seconds": "time_limit_seconds mora biti najmanje 60.",
      "author_id": "Polje author_id nije dopušteno."
    }
  }
}
```
**Pogreške:** `400` (neispravan JSON, neispravni podaci, nepostojeća kategorija), `401`, `403` (uloga *korisnik*), `415`.

## PATCH /kvizovi/{id}

Djelomična izmjena: šalju se samo polja koja se mijenjaju. Može se mijenjati i `status`
(`draft`, `published`, `withdrawn`). Objava uspijeva samo ako kviz ima pitanja i ako su sva odobrena.

**Ovlasti:** autor kviza (kreator) ili administrator
**Shema:** [`schemas/quiz-update.schema.json`](schemas/quiz-update.schema.json)

```bash
curl -X PATCH "{BASE}/kvizovi/12" \
  -H "Authorization: Bearer qh_..." -H "Content-Type: application/json" \
  -d '{"title": "Hrvatski otoci (novo)", "time_limit_seconds": null}'
```
Odgovor: `200`, tijelo s ažuriranim kvizom.

**Pogreške:** `400` (prazno tijelo, neispravna polja, objava bez odobrenih pitanja), `401`, `403` (tuđi kviz), `404`, `415`.

## DELETE /kvizovi/{id}

Briše kviz, njegova pitanja, pokušaje i sliku.

**Ovlasti:** autor kviza (kreator) ili administrator

```bash
curl -X DELETE "{BASE}/kvizovi/12" -H "Authorization: Bearer qh_..."
```
Odgovor: `204 No Content` (bez tijela).
**Pogreške:** `401`, `403`, `404`.

## GET /kategorije

Sve kategorije s brojem **objavljenih** kvizova.

**Ovlasti:** javno

```bash
curl "{BASE}/kategorije?format=xml"
```
```xml
<?xml version="1.0" encoding="UTF-8"?>
<response>
 <data>
  <item>
   <id>4</id>
   <name>Film i glazba</name>
   <slug>film-i-glazba</slug>
   <description>Filmovi, serije i glazba</description>
   <published_count>1</published_count>
  </item>
 </data>
 <meta>
  <total>14</total>
 </meta>
</response>
```

---

## Gdje aplikacija koristi API

Stranica **Kvizovi** (`/kvizovi`) učitava popis preko `GET /api/v1/kvizovi` (`public/assets/js/quiz-list.js`):
pretraga, filtriranje po kategoriji i straničenje rade bez ponovnog učitavanja stranice.
Ako JavaScript nije dostupan, isti popis iscrtava poslužitelj. Ako API ne odgovori, prikazuje se poruka o pogrešci.

## Provjera JSON Scheme iz naredbenog retka

```bash
php bin/validate-schema.php docs/schemas/quiz-create.schema.json docs/examples/quiz-valid.json
# VALJANO: docs/examples/quiz-valid.json odgovara shemi docs/schemas/quiz-create.schema.json

php bin/validate-schema.php docs/schemas/quiz-create.schema.json docs/examples/quiz-invalid.json
# NEVALJANO: docs/examples/quiz-invalid.json
#   - summary: Polje summary je obavezno.
#   - title: title mora imati najmanje 3 znakova.
#   - category_id: category_id mora biti tipa: integer.
#   - time_limit_seconds: time_limit_seconds mora biti najmanje 60.
#   - author_id: Polje author_id nije dopušteno.
```
Skripta koristi istu klasu (`App\Core\JsonSchema`) kojom API provjerava zahtjeve.
