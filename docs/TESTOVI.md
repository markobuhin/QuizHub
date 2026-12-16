# Pregled provedenih testova

Testirano 10. 12. 2026. na PHP 8.2.0 i MariaDB 10.4.27 (XAMPP), s testnim podacima iz `database/quiz_app.sql`.
Ručni scenariji provedeni su preko preglednika i cURL-a.

## Automatizirani testovi

```bash
php tests/run.php
```
50 provjera poslovne logike koje ne trebaju bazu:
- bodovanje sve tri vrste pitanja, uključujući pokušaj podmetanja ID-a odgovora iz drugog pitanja
- JSON Schema s valjanim i nevaljanim primjerom
- XML izlaz API-ja
- provjera unosa pitanja (sve tri vrste, prazni blokovi na obrascu „Novi kviz”)
- tekst automatskih novosti „Kviz dana” i „Novi kviz” (datum, escapeanje HTML-a, skraćivanje naslova)
- vidljivost kviza „samo za prijatelje” (javni kviz, neprijavljeni, autor, administrator)
- sanitizacija HTML-a
- svaka API ruta dokumentirana u OpenAPI specifikaciji

Rezultat: **Prošlo: 50, palo: 0**.

## Završna provjera uživo (15.12.2026.)

Prije predaje svi scenariji iz ovog dokumenta ponovno su provjereni **uživo**, skriptom koja kroz preglednik (Edge, Playwright) i izravnim API pozivima radi kao posjetitelj, korisnik, kreator i administrator, a stanje provjerava i u bazi. Baza je prije provjere spremljena i poslije vraćena.

| Skup provjera | Rezultat |
|---|---|
| registracija, prijava, sesija, ovlasti, CMS kviza, pretraga u CMS-u, javni dio, rješavanje, vlastiti API, vanjski servis (uspjeh i sva tri kvara), sigurnost datoteka i XSS, novosti i kategorije, prijatelji, ocjene, izazovi, kviz dana, odobravanje pitanja, zahtjevi za kreatora, mobitel 390 px, tamni način | **226 / 226** |
| kviz „samo za prijatelje” (gost, prijatelj, ne-prijatelj, administrator, API s tokenom i bez njega, kviz dana) | **36 / 36** |
| sve glavne stranice za sve četiri uloge: status, bez PHP upozorenja i JavaScript grešaka | **47 / 47** |
| automatizirani testovi (`php tests/run.php`) | **50 / 50** |

Nakon pojednostavljenja koda (16.12.) svi su skupovi ponovno pokrenuti: **226 / 226**, **36 / 36**, **47 / 47** i **50 / 50**. Dodatno je u pregledniku provjereno zvonce na mobitelu, odobravanje odabranih pitanja i filtriranje popisa preko API-ja.

## Scenariji iz uputa (pogl. 13)

| # | Scenarij | Očekivani rezultat | Dobiveni rezultat |
|---|---|---|---|
| 1 | Registracija s valjanim podacima | račun s ulogom *user*, prijava, preusmjeravanje na profil | ✅ 302 → `/profil`, uloga `user` |
| 2 | Registracija s nevaljanim podacima (kratko ime, loš e-mail, slaba lozinka, lozinke se ne podudaraju) | 422 i poruka uz svako polje | ✅ 422, 4 poruke uz polja |
| 3 | Registracija s postojećim e-mailom | odbijeno | ✅ „Račun s tom e-mail adresom već postoji.” |
| 4 | Prijava ispravnom lozinkom | prijava, novi ID sesije | ✅ 302 → `/` |
| 5 | Prijava pogrešnom lozinkom | odbijeno, poruka ne otkriva postoji li e-mail | ✅ 401 „Neispravan e-mail ili lozinka.” |
| 6 | Prijava deaktiviranim računom | odbijeno | ✅ 401 „Vaš račun je deaktiviran…” |
| 7 | Pristup administraciji bez prijave | preusmjeravanje na prijavu | ✅ 302 → `/prijava` |
| 8 | Kreator otvara ili šalje izmjenu tuđeg kviza (web) | 403 | ✅ 403 (GET i POST) |
| 9 | Kreator mijenja tuđi kviz preko API-ja | 403 | ✅ 403 „Možete mijenjati samo vlastite kvizove.” |
| 10 | Korisnik pokušava promijeniti vlastitu ulogu (`POST /admin/korisnici/3/uloga`) | 403, uloga nepromijenjena | ✅ 403 |
| 11 | Korisnik šalje `role_id=3` u obrascu profila | polje se ignorira | ✅ uloga ostaje `user` |
| 12 | Stvaranje, uređivanje, objava, povlačenje i brisanje kviza | sve radi; objava bez odobrenih pitanja odbijena | ✅ (web i API: 201, 200, 400 za objavu bez pitanja, 204) |
| 13 | Javni dohvat neobjavljenog kviza (web i API) | 404 | ✅ `/kvizovi/4` → 404, `GET /api/v1/kvizovi/4` → 404 |
| 14 | Javni dohvat obavijesti koja je nacrt | 404 (administrator vidi pregled) | ✅ 404 / admin 200 |
| 15 | Pretraživanje bez rezultata | poruka „Nema rezultata” | ✅ |
| 15a | Pretraživanje po nazivu kategorije (`?q=znanost`, web i API) | svi kvizovi iz kategorije Znanost | ✅ 3 kviza (prije popravka samo 1, jer se naziv kategorije nije pretraživao) |
| 16 | API: nevaljani podaci (`docs/examples/quiz-invalid.json`) | 400 s greškom po polju | ✅ 400, 5 grešaka |
| 17 | API: neispravan JSON / krivi Content-Type | 400 / 415 | ✅ |
| 18 | API: izmjena bez tokena / s neispravnim tokenom | 401 | ✅ 401 (oba slučaja) |
| 19 | API: nepostojeći zapis / putanja / metoda | 404 / 404 / 405 | ✅ |
| 20 | API: neispravan parametar straničenja (`?page=abc`) | 400 | ✅ |
| 21 | Nedostupnost vanjskog API-ja (`TRIVIA_MOCK=timeout`, `error`, `invalid`) | razumljiva poruka, aplikacija radi dalje | ✅ 502 s porukom; kategorije iz spremljenih podataka uz napomenu |
| 22 | Prijenos nedopuštene datoteke (PHP kod preimenovan u `.jpg`) | odbijeno prema stvarnom tipu | ✅ 422 „Dopuštene su samo JPG, PNG i WebP slike.” |
| 23 | Prikaz na mobilnom uređaju | sučelje se prilagođava širini | ✅ Edge, emulacija mobitela 390 px: početna, popis i detalj kviza, rješavanje, novosti, zvonce, prijatelji, uređivanje kviza i administracija |

## Dodatni scenariji (rješavanje kvizova)

| # | Scenarij | Očekivani rezultat | Dobiveni rezultat |
|---|---|---|---|
| 24 | Rješavanje kviza sa sve tri vrste pitanja, odgovor „  ROMA ” za „Rim” | 3/3, 100 % | ✅ |
| 25 | Dvostruka predaja istog pokušaja | drugi put odbijeno, rezultat se ne mijenja | ✅ „Ovaj pokušaj je već predan.” |
| 26 | Predaja nakon isteka vremena (kviz s ograničenjem 2 min) | odgovori se ne priznaju, vrijeme = ograničenje | ✅ 0/3, „2 min 0 s” |
| 27 | Otvaranje tuđeg pokušaja | 403 | ✅ |
| 28 | Pokretanje nacrta kviza | 404 | ✅ |
| 29 | POST bez CSRF tokena | 403 i poruka „Sesija je istekla” | ✅ 403 (prvotni 419 Apache je pretvarao u 500, ispravljeno) |
| 30 | Neprijavljeni korisnik na stranici kviza | gumb „Prijavite se za rješavanje” | ✅ |
| 31 | Ispravnost odgovora u HTML-u prije predaje | ne smije postojati | ✅ (`is_correct` se ne šalje) |
| 32 | XSS u sadržaju obavijesti (`<img onerror>`, `<script>`) | uklonjeno | ✅ |
| 33 | Uvoz iz Open Trivia DB: ponovni zahtjev unutar 5 s | zahtjev se ne šalje, poruka o čekanju | ✅ |
| 34 | Korisnik otvara uvoz pitanja / kreator uvozi u tuđi kviz | 403 | ✅ |
| 35 | Dohvat `.env`, `database/quiz_app.sql`, `src/*.php` preko Apachea | 403 | ✅ 403 |
| 36 | Cijeli tijek preko XAMPP Apachea (prijava, rješavanje, API s Bearer tokenom, uvoz pitanja) | radi | ✅ |
| 37 | Novosti: pretraga (`?q=kviz`), filtar (`?kategorija=2`), oboje zajedno, pojam bez rezultata | 8 / 2 / 1 / „Nema rezultata”; nacrt se ne broji | ✅ 8, 2, 1, 0 |
| 38 | Novosti: straničenje uz aktivan filtar | poveznice stranica zadržavaju `q` i `kategorija` | ✅ |
| 39 | Spremanje obavijesti s nepostojećom kategorijom (`category_id=999`) | 422, poruka uz polje | ✅ 422 |

## Prijatelji i osobne obavijesti

| # | Scenarij | Očekivani rezultat | Dobiveni rezultat |
|---|---|---|---|
| 40 | *korisnik* prihvaća zahtjev od *korisnik2* | prijatelji; *korisnik2* dobiva obavijest „korisnik je prihvatio…” | ✅ |
| 41 | Administrator odobrava zahtjev za kreatora (*korisnik2*) | *korisnik2*: „Postali ste kreator!”; njegov prijatelj *korisnik*: „Vaš prijatelj/ica korisnik2 postao/la je kreator.” | ✅ |
| 42 | *kreator* prvi put objavljuje kviz | njegov prijatelj *korisnik* dobiva obavijest s poveznicom na kviz | ✅ |
| 43 | Isti kviz se povuče pa ponovno objavi | nova obavijest se ne šalje | ✅ |
| 44 | Broj nepročitanih u izborniku; otvaranje „Mojih obavijesti” | broj (npr. 3) nestaje nakon otvaranja, nove su istaknute | ✅ |
| 45 | Zahtjev samom sebi / nepostojećem / deaktiviranom korisniku / postojećem prijatelju / dvaput istom | odbijeno s porukom; deaktivirani se ponaša kao nepostojeći | ✅ |
| 46 | Zahtjev korisniku koji je meni već poslao zahtjev | automatski prihvaćeno | ✅ |
| 47 | Uklanjanje tuđeg prijateljstva (ID para u kojem korisnik ne sudjeluje) | odbijeno, zapis ostaje | ✅ „Zapis ne postoji.” |
| 48 | „Dodaj za prijatelja” na stranici kviza; `back=//evil.com` | povratak na kviz; vanjska adresa se ne prihvaća | ✅ |
| 49 | `/prijatelji` i `/moje-obavijesti` bez prijave | preusmjeravanje na prijavu | ✅ 302 → `/prijava` |

## Ocjene, statistika, kviz dana, tamni način

| # | Scenarij | Očekivani rezultat | Dobiveni rezultat |
|---|---|---|---|
| 50 | Ocjena kviza koji korisnik nije riješio | odbijeno | ✅ „Kviz možete ocijeniti tek kad ga riješite.” |
| 51 | Ocjena izvan 1–5 (`rating=7`) | odbijeno | ✅ „Odaberite ocjenu od 1 do 5.” |
| 52 | Ponovna ocjena istog kviza | postojeća se mijenja (jedinstveni ključ), ne nastaje nova | ✅ „Ocjena je izmijenjena.” |
| 53 | Komentar `<script>alert(1)</script>` | prikazan kao tekst (escapiran) | ✅ |
| 54 | Brisanje tuđe ocjene (korisnik) / administrator briše bilo koju | 403 / obrisano | ✅ 403 / 302 |
| 55 | Sortiranje `?sort=ocjena`, `?sort=popularni` (web i API); `?sort=x` u API-ju | ispravan redoslijed; 400 | ✅ |
| 56 | ~~Izazov prijatelju na riješeni kviz~~ | *izazovi prijateljima uklonjeni 16.12.2026. (vidi 127–131)* | – |
| 57 | ~~Isti izazov dvaput / ne-prijatelju / bez rješavanja~~ | *izazovi prijateljima uklonjeni 16.12.2026. (vidi 127–131)* | – |
| 58 | ~~Izazvani rješava kviz~~ | *izazovi prijateljima uklonjeni 16.12.2026. (vidi 127–131)* | – |
| 59 | ~~Odbijanje izazova~~ | *izazovi prijateljima uklonjeni 16.12.2026. (vidi 127–131)* | – |
| 60 | Statistika kao administrator / kao korisnik | 200 / 403 | ✅ |
| 61 | Kviz dana bez odabira administratora | automatski izbor, mijenja se u ponoć | ✅ |
| 62 | Tamni način: gumb u zaglavlju, pamti se nakon osvježavanja; bez izbora prati postavku sustava | sve stranice čitljive, grafovi u boji za tamnu podlogu | ✅ (snimke zaslona provjerene) |
| 63 | Boja grafova (`#1f5f8f` svijetlo, `#6aa6d6` tamno) i gumba | kontrast grafova prema podlozi ≥ 3:1 (6,8 i 6,2), bijeli tekst na gumbu ≥ 4,5:1 u obje teme | ✅ izračunato prema formuli WCAG |

## Kviz dana (odabir administratora i prijedlozi kreatora)

| # | Scenarij | Očekivani rezultat | Dobiveni rezultat |
|---|---|---|---|
| 64 | Obrazac kviza (kreator) | nema polja za datum kviza dana; ima „Predloži za kviz dana” | ✅ |
| 65 | Kreator predlaže svoj objavljeni kviz | prijedlog spremljen, svi administratori dobivaju obavijest, u izborniku broj prijedloga | ✅ |
| 66 | Prijedlog nacrta / ponovni prijedlog dok prvi čeka / prijedlog tuđeg kviza | odbijeno / odbijeno / 403 | ✅ |
| 67 | Kreator ili korisnik otvara `/admin/kviz-dana` ili šalje POST za postavljanje | 403 | ✅ 403 |
| 68 | Admin odobrava prijedlog za 13.12. | kviz u rasporedu, prijedlog zatvoren (transakcija), kreator obaviješten; ponovno odobravanje odbijeno | ✅ |
| 69 | Admin odbija prijedlog | kreator obaviješten, na stranici kviza piše „nije odabran” i može predložiti ponovno | ✅ |
| 70 | Admin ručno postavlja kviz; zamjena za isti dan; prošli datum; nacrt; neispravan datum | postavljeno / zamijenjeno uz poruku / odbijeno / odbijeno / odbijeno | ✅ |
| 71 | „Vrati na automatski” | taj dan opet bira rotacija | ✅ |
| 72 | Postavljeni kviz kasnije povučen | taj dan prikazuje automatski izbor, raspored to označava | ✅ |
| 73 | Početna stranica i API (`is_daily`) | prikazuju kviz koji je postavio admin | ✅ |

## Odobravanje pitanja (14.12., pojednostavljeno 16.12.)

> Od 16.12. odobravanje je obično slanje obrasca (bez osvježavanja dijela stranice JavaScriptom): nakon klika poslužitelj vraća korisnika na isto pitanje (`#pitanje-N`) s porukom, a traka s alatima više se ne lijepi uz vrh. Scenariji 74–77, 79 i 81–82 ponovno su provjereni i prolaze; 78 (ljepljiva traka) i varijanta „422 (fetch)” iz 80 više ne postoje.

Ispitano u pregledniku (Edge, upravljan skriptom preko DevTools protokola) na kvizu s 12 pitanja, od kojih su 2 odobrena, te curlom za varijantu bez JavaScripta.

| # | Scenarij | Očekivani rezultat | Dobiveni rezultat |
|---|---|---|---|
| 74 | Klik na „Odobri” kod 9. pitanja (stranica scrollana dolje) | oznaka se mijenja u „Odobreno”, gumb u „Ukloni odobrenje”, naslov 3/12; stranica se ne učitava ponovno i ne skače na vrh | ✅ isti URL, scroll sačuvan |
| 75 | „Ukloni odobrenje” | pitanje opet „Čeka odobrenje” i ponovno dobiva kvačicu | ✅ |
| 76 | Označene 2 kvačice → „Odobri odabrana (2)” | obje odobrene, poruka „Odobreno pitanja: 2.”, kvačice nestaju, gumb onemogućen dok ništa nije označeno | ✅ |
| 77 | „Odobri sva” | 12/12, traka s alatima se skriva | ✅ |
| 78 | Traka „Odobri odabrana” dok se scrolla (računalo i mobitel 390 px) | lijepi se ispod zaglavlja | ✅ |
| 79 | Grupno odobravanje s ID-jem pitanja iz tuđeg kviza i neispravnim ID-jem | tuđe pitanje se ne mijenja; poruka broji samo stvarno odobrena pitanja | ✅ |
| 80 | „Odobri odabrana” bez ijedne kvačice | 422 (fetch) / poruka o grešci (bez JS-a) | ✅ |
| 81 | Bez JavaScripta: „Odobri” / „Odobri odabrana” | preusmjerenje na `…/uredi#pitanje-N` / `…/uredi#pitanja`, korisnik ostaje na istom mjestu | ✅ |
| 82 | Zahtjev bez CSRF tokena | 403 | ✅ 403 |

## Pitanja na obrascu „Novi kviz” (14.12.)

Ispitano curlom kao kreator i u pregledniku (Edge, upravljan skriptom preko DevTools protokola). Baza je nakon testa vraćena iz sigurnosne kopije.

| # | Scenarij | Očekivani rezultat | Dobiveni rezultat |
|---|---|---|---|
| 83 | Obrazac „Novi kviz” | prikazuje se jedan prazan blok pitanja i gumb „+ Dodaj još jedno pitanje”; „Ukloni pitanje” skriven dok postoji samo jedan blok | ✅ |
| 84 | Dva puta „+ Dodaj još jedno pitanje”, zatim vrsta „Nadopunjavanje” u drugom bloku | 3 bloka (Pitanje 1–3), drugi prikazuje polje za prihvatljive odgovore umjesto ponuđenih | ✅ |
| 85 | „Ukloni pitanje” na prvom bloku | blok nestaje, ostali se prenumeriraju (1, 2) | ✅ |
| 86 | Spremanje s 2 ispravna pitanja i jednim praznim blokom | kviz (nacrt) i 2 pitanja s odgovorima, prazan blok preskočen; pitanje bez kvačice „odobreno” sprema se kao neodobreno | ✅ |
| 87 | Jedno ispravno i jedno neispravno pitanje (dva točna kod „jedan točan odgovor”) | 422, poruka uz pitanje, upisani podaci ostaju; **ne sprema se ni kviz ni ispravno pitanje** | ✅ |
| 88 | Spremanje bez pitanja | kviz se sprema kao i prije, poruka da treba dodati pitanja | ✅ |
| 89 | Postojeći obrazac „+ Dodaj pitanje” nakon izmjene (ispravno i neispravno pitanje) | 302 / 422 s istim porukama kao prije | ✅ |

## „Prijatelji prvo” i kviz s jednim pokušajem (14.12.)

Ispitano curlom i u pregledniku (Edge) kao `korisnik` (prijatelj s `kreator`), `korisnik2` i `kreator`. Baza je nakon testa vraćena iz sigurnosne kopije.

| # | Scenarij | Očekivani rezultat | Dobiveni rezultat |
|---|---|---|---|
| 90 | Popis kvizova kao prijavljen korisnik / kao posjetitelj | kvačica „Prijatelji prvo” vidljiva samo prijavljenom | ✅ |
| 91 | „Prijatelji prvo” uključeno (najnoviji) | 5 kvizova prijatelja `kreator` na vrhu s oznakom „Od prijatelja”, zatim ostali; ukupan broj isti | ✅ |
| 92 | „Prijatelji prvo” + „Najbolje ocijenjeni”, pa 2. stranica | unutar obje skupine vrijedi sortiranje po ocjeni; straničenje zadržava filtar | ✅ |
| 93 | Posjetitelj otvori `?prijatelji=1` | parametar se zanemaruje, običan redoslijed | ✅ |
| 94 | Klik na kvačicu (JavaScript) | stranica se učita s `?prijatelji=1` (popis iscrtava poslužitelj, jer API nema sesiju) | ✅ |
| 95 | Kreator stvori kviz s kvačicom „Kviz se može riješiti samo jednom” | spremljeno (`single_attempt = 1`), kvačica ostaje uključena na obrascu „Uredi” | ✅ |
| 96 | Detalj takvog kviza prije rješavanja | oznaka „Samo jedan pokušaj” i napomena „Imate samo jedan pokušaj.” | ✅ |
| 97 | Rješavanje pa ponovni klik „Riješi kviz” (POST) | preusmjerenje na postojeći rezultat s porukom; u bazi samo 1 pokušaj; na detalju umjesto gumba „Pogledaj svoj rezultat” | ✅ |
| 98 | Nedovršen pokušaj kojem je isteklo vrijeme, pa ponovni start | pokušaj se zaključa s 0 bodova i otvara se njegov rezultat; novi pokušaj se ne stvara | ✅ |
| 99 | ~~Izazov prijatelju kod kviza s jednim pokušajem~~ | *izazovi prijateljima uklonjeni 16.12.2026. (vidi 127–131)* | – |
| 100 | API: `GET /kvizovi/{id}` i `PATCH` naslova | `"single_attempt": true`; nakon PATCH-a vrijednost ostaje `true` | ✅ |
| 101 | Prvo otvaranje stranice u danu (početna, Novosti ili bilo koja stranica s zvoncem) | nastaje novost „Kviz dana 15.12.2026.: …” s poveznicom na današnji kviz dana; u zvoncu je nepročitana | ✅ |
| 102 | Administrator za današnji dan postavi drugi kviz | stara novost „Kviz dana” se briše, nastaje nova za novi kviz; u bazi je uvijek najviše jedna (`daily_day` je UNIQUE) | ✅ |
| 103 | Novi dan (novost od jučer još postoji) | jučerašnja novost se briše i nastaje današnja | ✅ |
| 104 | *admin* prvi put objavi kviz | nastaje objavljena novost „Novi kviz: …” s kategorijom kviza i gumbom „Otvori kviz”; prijatelji autora dobivaju i osobnu obavijest | ✅ |
| 105 | *kreator* prvi put objavi kviz | novost **ne** nastaje (Novosti se ne pune svakim kvizom); prijatelji dobivaju osobnu obavijest | ✅ |
| 106 | *admin* povuče pa ponovno objavi isti kviz | nova novost se ne stvara (samo prva objava) | ✅ |
| 107 | *kreator* na obrascu kviza uključi „Kviz vide samo moji prijatelji” i spremi | spremljeno (`friends_only = 1`), kvačica ostaje uključena; na detalju oznaka „Samo prijatelji” | ✅ |
| 108 | Neprijavljeni posjetitelj: popis, pretraga, `/kvizovi/{id}` | kviz se ne prikazuje ni ne pronalazi; detalj vraća **404** (ne otkriva se da postoji) | ✅ |
| 109 | API bez tokena: popis, detalj, rang lista | kviz nije u popisu; detalj i rang lista vraćaju 404 | ✅ |
| 110 | Prijatelj autora (*korisnik*): popis, pretraga, detalj, rješavanje, početna | vidi ga s oznakom u popisu i pretrazi (popis tada iscrtava poslužitelj, jer javni API nema sesiju), otvara i rješava ga | ✅ |
| 111 | Korisnik koji nije prijatelj autora (*korisnik2*): popis, detalj, POST rješavanja i ocjene | ne vidi ga; detalj, rješavanje i ocjena vraćaju 404 | ✅ |
| 112 | API s tokenom prijatelja / tokenom korisnika koji nije prijatelj | 200 i `"friends_only": true`, kviz u popisu / 404 | ✅ |
| 113 | ~~Izazov prijatelju kod kviza samo za prijatelje~~ | *izazovi prijateljima uklonjeni 16.12.2026. (vidi 127–131)* | – |
| 114 | Administrator: detalj i popis | vidi kviz | ✅ |
| 115 | Kviz dana: kreator ga predloži / admin ga postavi (izbornik i izravni POST) | odbijeno porukom; izbornik ga ne nudi; ništa se ne sprema | ✅ |
| 116 | Današnji kviz dana postane „samo za prijatelje” | početna automatski bira drugi javni kviz, a novost „Kviz dana” se zamijeni | ✅ |
| 117 | *admin* objavi novi kviz „samo za prijatelje” | novost „Novi kviz” ne nastaje (Novosti vide svi) | ✅ |
| 118 | Prijateljstvo prestane / ponovno nastane | bivši prijatelj dobiva 404; ponovno prijatelj opet vidi kviz | ✅ |
| 119 | Autor isključi opciju | kviz je opet vidljiv svima | ✅ |
| 120 | Obrazac „Uredi kviz” za kviz samo za prijatelje | okvir „Kviz dana” objašnjava da takav kviz ne može biti kviz dana i ne nudi gumb „Predloži” (javni kviz ga i dalje nudi) | ✅ |
| 121 | CMS: pretraga „rim” kao kreator / pojam iz tuđeg kviza | pronalazi „Rimsko Carstvo” / „Nema rezultata” (kreator ne vidi tuđe kvizove ni pretragom) | ✅ |
| 122 | CMS: filtar po statusu, pretraga + status, nepoznat status `?status=hakiran`, znak `%` | samo nacrti / oba uvjeta / zanemaruje se / traži se doslovno | ✅ |
| 123 | CMS kao administrator: pretraga po autoru i kategoriji | pronalazi kvizove autora *kreator* / kategorije Geografija; prikazuje broj pronađenih | ✅ |
| 124 | Sigurnosna zaglavlja na web stranicama i API-ju | `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`; nema `X-Powered-By` | ✅ |
| 125 | Zahtjev `HEAD /` | 200 (kao GET, bez tijela) | ✅ |
| 126 | Mobitel 390 px (emulacija): 8 javnih stranica, 6 stranica prijavljenog korisnika, 3 stranice CMS-a, zvonce | nijedna stranica nema vodoravno pomicanje; prozorčić zvonca stane u širinu ekrana | ✅ |

## Uklanjanje izazova i statistike s profila (16.12.2026.)

Izazovi prijateljima i blok „Moji rezultati” na profilu uklonjeni su jer su bili suvišni. Tablica `challenges` obrisana je iz baze i iz `database/quiz_app.sql`.

| # | Scenarij | Očekivani rezultat | Dobiveni rezultat |
|---|---|---|---|
| 127 | `GET /izazovi`, `POST /kvizovi/1/izazovi`, `POST /izazovi/1/odbij` | 404 (rute više ne postoje) | ✅ |
| 128 | Profil korisnika (`/profil`) | podaci računa, lozinka, zahtjev za kreatora (i API tokeni za kreatora); nema „Moji rezultati” ni statistike | ✅ |
| 129 | Detalj riješenog kviza | nema okvira „Izazovi prijatelja”; ocjenjivanje i rang lista rade | ✅ |
| 130 | Rješavanje i predaja kviza, stranica rezultata | rezultat i pregled odgovora bez dijela o izazovu; nema gumba „Moji rezultati” | ✅ |
| 131 | Izbornik korisnika i administratorska statistika | izbornik nema „Izazovi” ni brojač; statistika nema pločicu „Izazovi” | ✅ |
