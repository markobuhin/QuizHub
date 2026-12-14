# Dijagrami i opis rada aplikacije

Dijagrami su u formatu **Mermaid**. GitHub ih prikazuje automatski. Lokalno otvorite **`docs/dijagrami.html`**
u pregledniku (dvoklik na datoteku; za crtanje dijagrama potreban je internet jer se Mermaid učitava s CDN-a).
HTML se izrađuje iz ove datoteke naredbom `php bin/docs-html.php`. Objašnjenje koda je u [OBJASNJENJE-KODA.md](OBJASNJENJE-KODA.md).

Model baze (ER dijagram) je zaseban: [ER-dijagram.md](ER-dijagram.md).

Sadržaj:
1. Arhitektura
2. Put jednog zahtjeva
3. Uloge i ovlasti
4. Provjera pristupa i greške
5. Registracija, prijava i odjava
6. Životni ciklus kviza
7. Pitanja i odobravanje
8. Rješavanje kviza
9. Prijateljstva
10. Izazovi
11. Zahtjev za ulogu kreatora
12. Kviz dana
13. Novosti
14. Osobne obavijesti (zvonce)
15. Vlastiti REST API
16. Uvoz pitanja iz Open Trivia DB
17. Što se može događati po ulogama
18. Rubni slučajevi i poznata ograničenja

---

## 1. Arhitektura

Aplikacija nema framework. Javna je samo mapa `public/`, a svaki zahtjev prolazi kroz jednu ulaznu točku.

```mermaid
flowchart LR
    B["Preglednik<br/>(HTML obrasci, fetch)"] --> H[".htaccess<br/>sve u public/"]
    K["Vanjski klijent<br/>(curl, Swagger UI)"] --> H
    H --> I["public/index.php<br/>sve rute"]
    I --> R["Router<br/>CSRF za POST, 404, 405"]
    R --> C["Kontroleri<br/>src/Controllers"]
    R --> A["API kontroleri<br/>src/Controllers/Api"]
    C --> M["Modeli<br/>src/Models (PDO)"]
    A --> M
    C --> S["Servisi<br/>Notifier, OpenTriviaClient,<br/>QuestionInput"]
    S --> M
    M --> D[("MySQL / MariaDB<br/>18 tablica")]
    S --> O["Open Trivia DB<br/>opentdb.com"]
    C --> V["Predlošci<br/>views/ (ispis kroz e())"]
    A --> J["JSON / XML<br/>ApiResponse"]
```

## 2. Put jednog zahtjeva

Primjer: kreator sprema izmjene svojeg kviza.

```mermaid
sequenceDiagram
    autonumber
    actor U as Kreator
    participant R as Router
    participant C as QuizManageController
    participant A as Auth
    participant M as Model Quiz
    participant DB as MySQL
    U->>R: POST /upravljanje/kvizovi/5 (obrazac + CSRF token)
    R->>R: provjera CSRF tokena
    alt neispravan token
        R-->>U: 403 (istekla sesija ili lažni zahtjev)
    end
    R->>C: update(5)
    C->>A: requireRole(creator, admin)
    A->>DB: ponovno učitaj korisnika (je li aktivan, koja je uloga)
    alt nije prijavljen ili je deaktiviran
        A-->>U: preusmjerenje na /prijava
    else pogrešna uloga
        A-->>U: 403
    end
    C->>M: find(5)
    alt kviz ne postoji
        C-->>U: 404
    else kviz nije njegov i nije admin
        C-->>U: 403
    end
    C->>C: provjera polja (Validator, sanitizacija HTML-a)
    alt greške u unosu
        C-->>U: 422, isti obrazac s porukama uz polja
    else sve ispravno
        C->>M: update(...)
        M->>DB: UPDATE s pripremljenim upitom
        C-->>U: 302 na /uredi + poruka „spremljeno”
    end
```

## 3. Uloge i ovlasti

Svaka viša uloga ima sve što ima niža. Registracijom se uvijek dobiva uloga **korisnik**.

```mermaid
flowchart LR
    P["Posjetitelj (bez prijave)<br/>• kvizovi, pretraga, detalj kviza, rang lista<br/>• novosti<br/>• registracija i prijava<br/>• javni API (GET)"]
    K["Korisnik<br/>• rješavanje kvizova, rezultati<br/>• popis s filtrom „Prijatelji prvo”<br/>• ocjene i komentari<br/>• profil, lozinka<br/>• prijatelji, izazovi, zvonce<br/>• zahtjev za ulogu kreatora"]
    R["Kreator (urednik)<br/>• CMS za VLASTITE kvizove<br/>• pitanja već na obrascu „Novi kviz”<br/>• opcija „samo jedan pokušaj”<br/>• pitanja i odobravanje<br/>• uvoz iz Open Trivia DB<br/>• prijedlog za kviz dana<br/>• API tokeni (POST, PATCH, DELETE)"]
    A["Administrator<br/>• svi kvizovi<br/>• korisnici, uloge, aktivacija<br/>• kategorije, novosti<br/>• zahtjevi za kreatora, kviz dana<br/>• statistika, brisanje tuđih ocjena"]
    P -->|registracija| K
    K -->|zahtjev koji odobri admin| R
    R -->|admin promijeni ulogu| A
```

## 4. Provjera pristupa i greške

```mermaid
flowchart TD
    Z["Zahtjev"] --> RT{"Postoji ruta?"}
    RT -- ne --> E404a["404"]
    RT -- "da, kriva metoda" --> E405["405"]
    RT -- da --> PO{"POST na web?"}
    PO -- da --> CS{"CSRF token ispravan?"}
    CS -- ne --> E403c["403 (stranica 419)"]
    CS -- da --> LG
    PO -- ne --> LG{"Treba prijava?"}
    LG -- ne --> OK["Stranica"]
    LG -- da --> PR{"Prijavljen i aktivan?"}
    PR -- ne --> PRJ["Preusmjerenje na /prijava<br/>s porukom"]
    PR -- da --> UL{"Ima potrebnu ulogu?"}
    UL -- ne --> E403["403"]
    UL -- da --> ZP{"Zapis postoji?<br/>(i objavljen, ako je javni)"}
    ZP -- ne --> E404["404"]
    ZP -- da --> VL{"Njegov zapis ili admin?<br/>(kvizovi, pitanja, rezultati)"}
    VL -- ne --> E403b["403"]
    VL -- da --> OK
```

API ne koristi preusmjerenja: bez tokena ili s neispravnim tokenom vraća **401**, bez ovlasti **403**, a greške su JSON (ili XML).

## 5. Registracija, prijava i odjava

```mermaid
flowchart TD
    R1["Registracija"] --> V1{"Ispravno?<br/>ime 3-30 (slova, brojke, _)<br/>e-mail ispravan i jedinstven<br/>lozinka 8+ sa slovom i brojkom<br/>lozinke se podudaraju"}
    V1 -- ne --> E1["422, poruka uz svako polje"]
    V1 -- da --> U1["Novi račun, uloga KORISNIK<br/>password_hash"] --> P1["Odmah prijavljen → /profil"]

    L1["Prijava"] --> V2{"E-mail i lozinka točni?"}
    V2 -- ne --> E2["401: „Neispravan e-mail ili lozinka.”<br/>(isto vrijeme odgovora i za nepostojeći e-mail)"]
    V2 -- da --> V3{"Račun aktivan?"}
    V3 -- ne --> E3["401: račun je deaktiviran"]
    V3 -- da --> S1["Novi ID sesije, novi CSRF token → /"]

    O1["Odjava (POST)"] --> S2["Sesija se briše, novi ID → /"]
```

Korisnik se pri **svakom** zahtjevu ponovno učitava iz baze. Ako ga administrator deaktivira ili mu promijeni ulogu, to vrijedi već na sljedećem kliku.

## 6. Životni ciklus kviza

```mermaid
stateDiagram-v2
    state "Nacrt" as draft
    state "Objavljen" as published
    state "Povučen" as withdrawn
    [*] --> draft: stvori kviz (web ili API)
    draft --> published: objavi (barem 1 pitanje i sva odobrena)
    withdrawn --> published: ponovno objavi (isti uvjet)
    published --> withdrawn: povuci iz javnog prikaza
    draft --> withdrawn: povuci
    draft --> [*]: obriši
    published --> [*]: obriši
    withdrawn --> [*]: obriši
```

- Kviz uvijek nastaje kao **nacrt**, i na webu i preko API-ja. Na obrascu „Novi kviz” mogu se odmah upisati i pitanja; kviz i pitanja spremaju se u jednoj transakciji.
- **Javno** se vide samo objavljeni kvizovi. Nacrt i povučen kviz vraćaju **404** svima osim autora i administratora, koji vide pregled.
- Pri **prvoj** objavi autorovi prijatelji dobivaju obavijest. Ponovna objava nakon povlačenja ne šalje obavijest.
- **Brisanje** briše i pitanja, odgovore, pokušaje, ocjene, izazove i prijedloge za kviz dana. Novost povezana s kvizom ostaje, samo bez poveznice.
- Kreator radi samo sa **svojim** kvizovima, administrator sa svima.

## 7. Pitanja i odobravanje

```mermaid
stateDiagram-v2
    state "Čeka odobrenje" as pending
    state "Odobreno" as approved
    [*] --> approved: ručni unos (kvačica „odobreno” je zadano uključena)
    [*] --> pending: ručni unos bez kvačice
    [*] --> pending: uvoz iz Open Trivia DB (uvijek)
    pending --> approved: Odobri / Odobri odabrana / Odobri sva
    approved --> pending: Ukloni odobrenje
    pending --> [*]: obriši
    approved --> [*]: obriši
```

- Vrste: **jedan točan odgovor** (2-6 ponuđenih, točno 1 točan), **više točnih** (barem 1 točan, ali ne svi), **nadopunjavanje** (1-10 prihvatljivih odgovora, bez razlike velikih i malih slova).
- Pitanja se dodaju na obrascu „Novi kviz”, gumbom „+ Dodaj pitanje” na stranici kviza ili uvozom iz Open Trivia DB.
- Odobravanje radi bez osvježavanja stranice (JavaScript), a bez JavaScripta preko običnih obrazaca.
- U rješavanju i bodovanju sudjeluju **samo odobrena** pitanja.

## 8. Rješavanje kviza

```mermaid
sequenceDiagram
    autonumber
    actor K as Korisnik
    participant AC as AttemptController
    participant AT as Model Attempt
    participant CH as Izazovi
    participant DB as MySQL
    K->>AC: Rješavaj (POST /kvizovi/5/rjesavaj)
    AC->>AC: prijavljen? kviz objavljen? u razdoblju dostupnosti? ima odobrenih pitanja?
    alt nešto od toga ne vrijedi
        AC-->>K: povratak s porukom (ili prijava, ili 404)
    end
    opt kviz „Samo jedan pokušaj” i korisnik ga je već riješio
        AC-->>K: preusmjerenje na postojeći rezultat (novi pokušaj se ne otvara)
    end
    AC->>AT: postoji nedovršen pokušaj unutar vremena?
    alt postoji
        AT-->>K: nastavak istog pokušaja
    else postoji, ali vrijeme je isteklo
        AT->>DB: zaključaj ga s 0 bodova
        AT-->>K: kod kviza s jednim pokušajem: njegov rezultat, inače novi pokušaj
    else ne postoji
        AT->>DB: novi pokušaj (started_at = NOW)
        AC-->>K: pitanja bez oznaka točnih odgovora
    end
    K->>AC: Predaj odgovore (POST /pokusaji/9)
    AC->>AC: je li to njegov pokušaj? (inače 403)
    AC->>AT: finish (transakcija, SELECT ... FOR UPDATE)
    AT->>DB: vrijeme računa baza (TIMESTAMPDIFF)
    alt prekoračeno vrijeme + 10 s tolerancije
        AT->>DB: 0 bodova, pokušaj ostaje zapisan
    else na vrijeme
        AT->>DB: bodovi, točnost, vrijeme, svaki odgovor
    end
    alt dvostruko slanje
        AT-->>K: poruka „već predan”
    end
    AC->>CH: završi izazove koje je korisnik dobio za ovaj kviz
    CH->>DB: obavijest izazivaču s ishodom
    AC-->>K: rezultat + pregled odgovora + rang lista
```

- **Bodovanje** se radi samo na poslužitelju: 1 bod po pitanju. Kod „više točnih” moraju biti označeni točno svi točni odgovori.
- Broj pokušaja nije ograničen, osim kad kreator uključi **„Kviz se može riješiti samo jednom”**: tada se nakon prvog pokušaja (i nakon isteklog nedovršenog pokušaja) umjesto novog pokušaja otvara rezultat. **Rang lista** uzima najbolji pokušaj svakog korisnika: veća točnost, pa kraće vrijeme; prikazuje se prvih 10.
- **Rezultat** vidi samo vlasnik pokušaja i administrator. Svi ostali, pa i autor kviza, dobivaju 403.
- Nakon rješavanja korisnik može **ocijeniti** kviz (1-5, uz neobavezan komentar), jednom po kvizu; ponovna ocjena mijenja staru.

### Popis kvizova i filtar „Prijatelji prvo”

```mermaid
flowchart TD
    L["Stranica Kvizovi<br/>pretraga, kategorija, redoslijed"] --> P{"Prijavljen i uključeno<br/>„Prijatelji prvo”?"}
    P -- ne --> API["quiz-list.js dohvaća GET /api/v1/kvizovi<br/>(bez osvježavanja stranice)"]
    P -- da --> SRV["Poslužitelj iscrtava popis<br/>(API nema sesiju, pa ne zna tko je prijatelj)"]
    SRV --> F["Friendship::friendIds(korisnik)"]
    F --> O["ORDER BY (autor je prijatelj) DESC,<br/>zatim odabrani redoslijed"]
    O --> R["Kvizovi prijatelja na vrhu s oznakom „Od prijatelja”,<br/>zatim ostali"]
    API --> R2["Običan redoslijed"]
```

## 9. Prijateljstva

```mermaid
stateDiagram-v2
    state "Nisu prijatelji" as none
    state "Zahtjev poslan" as pending
    state "Prijatelji" as friends
    [*] --> none
    none --> pending: A šalje zahtjev B-u (B dobiva obavijest)
    pending --> friends: B prihvaća (A dobiva obavijest)
    pending --> friends: B i sam pošalje zahtjev A-u (automatsko prihvaćanje)
    pending --> none: B odbija ili A povlači zahtjev
    friends --> none: bilo tko ukloni prijatelja
```

Zahtjev se ne može poslati sebi, nepostojećem ili deaktiviranom korisniku, ni nekome tko je već prijatelj ili već ima zahtjev na čekanju.

## 10. Izazovi

```mermaid
stateDiagram-v2
    state "Na čekanju" as pending
    state "Završen" as completed
    state "Odbijen" as declined
    [*] --> pending: izazivač riješio kviz i izaziva PRIJATELJA (prijatelj dobiva obavijest)
    note right of pending
        Kod kviza „Samo jedan pokušaj” ne može se
        izazvati prijatelj koji ga je već riješio.
    end note
    pending --> completed: izazvani riješi isti kviz (izazivač dobiva ishod)
    pending --> declined: izazvani odbije (izazivač dobiva obavijest)
    completed --> [*]
    declined --> [*]
```

Pobjednik: **veća točnost**, a kod iste točnosti **kraće vrijeme**. Isto vrijeme je neriješeno. Za isti kviz i istog prijatelja može postojati samo jedan izazov na čekanju.

## 11. Zahtjev za ulogu kreatora

```mermaid
stateDiagram-v2
    state "Na čekanju" as pending
    state "Odobren" as approved
    state "Odbijen" as rejected
    [*] --> pending: korisnik pošalje zahtjev (najviše jedan na čekanju)
    pending --> approved: admin odobri (uloga postaje KREATOR)
    pending --> rejected: admin odbije
    rejected --> pending: korisnik može poslati novi zahtjev
    approved --> [*]
```

Kad je zahtjev odobren, obavijest dobivaju korisnik i svi njegovi prijatelji. Kod odbijanja obavijest dobiva samo korisnik. Odluka se sprema u transakciji, pa se isti zahtjev ne može obraditi dvaput.

## 12. Kviz dana

```mermaid
flowchart TD
    KR["Kreator: Predloži za kviz dana<br/>(samo objavljen vlastiti kviz,<br/>jedan prijedlog na čekanju)"] --> N1["Svi administratori dobivaju obavijest"]
    N1 --> AD{"Administrator"}
    AD -- "prihvati za dan" --> P1["Taj kviz je kviz dana<br/>(zamjenjuje prethodni za taj dan)<br/>kreator dobiva obavijest"]
    AD -- odbij --> P2["Prijedlog odbijen<br/>kreator dobiva obavijest"]
    AD -- "sam odabere kviz i dan" --> P3["Ručno postavljen kviz dana"]
    AD -- "ukloni za dan" --> AU
    DAN["Prikaz na početnoj za danas"] --> Q{"Postoji ručni izbor<br/>i kviz je još dostupan?"}
    Q -- da --> P4["Prikaži ručno odabrani"]
    Q -- ne --> AU["Automatski izbor:<br/>objavljeni i dostupni kvizovi,<br/>svaki dan sljedeći po redu"]
```

Kviz dana bira **samo administrator**. Kreator ga može samo predložiti.

## 13. Novosti

```mermaid
stateDiagram-v2
    state "Nacrt" as draft
    state "Objavljena" as published
    [*] --> draft: admin spremi novost
    [*] --> published: admin spremi i odmah objavi
    draft --> published: objavi
    published --> draft: povuci iz javnog prikaza
    draft --> [*]: obriši
    published --> [*]: obriši
```

- Novosti piše samo administrator (uređivač Quill, HTML se sanitizira). Mogu imati kategoriju i poveznicu na objavljeni kviz.
- Javno se vide samo objavljene. Nacrt vraća **404** svima osim administratoru.
- U zvoncu, na kartici „Novosti”, prijavljeni korisnik vidi novosti koje još nije otvorio. Otvaranje ili ✕ bilježi da ju je vidio (tablica `announcement_reads`); novost ostaje na stranici /obavijesti.

## 14. Osobne obavijesti (zvonce)

```mermaid
flowchart LR
    F1["Zahtjev za prijateljstvo"] --> T1["primatelj"]
    F2["Prihvaćeno prijateljstvo"] --> T2["pošiljatelj zahtjeva"]
    C1["Odobren zahtjev za kreatora<br/>ili admin promijeni ulogu u kreator"] --> T3["korisnik i svi njegovi prijatelji"]
    C2["Odbijen zahtjev za kreatora"] --> T4["korisnik"]
    I1["Novi izazov"] --> T5["izazvani prijatelj"]
    I2["Izazov odbijen ili završen"] --> T6["izazivač"]
    D1["Prijedlog za kviz dana"] --> T7["svi administratori"]
    D2["Prijedlog prihvaćen ili odbijen"] --> T8["kreator koji je predložio"]
    Q1["Prva objava kviza"] --> T9["autorovi prijatelji"]
```

- Kartica **„Za mene”**: zadnjih 20 osobnih obavijesti. Otvaranjem zvonca sve postaju pročitane.
- ✕ briše jednu obavijest, „Obriši sve” briše sve vlastite obavijesti.
- Obavijest se **ne** šalje za: povlačenje ili brisanje kviza, ocjene, uklanjanje prijatelja, deaktivaciju, ručno postavljanje kviza dana.

## 15. Vlastiti REST API

```mermaid
sequenceDiagram
    autonumber
    actor K as Klijent (curl, Swagger UI)
    participant API as /api/v1
    participant T as ApiToken
    participant DB as MySQL
    K->>API: GET /kvizovi?q=rim&page=1
    API-->>K: 200 JSON (data + meta), samo objavljeni kvizovi
    K->>API: POST /kvizovi bez tokena
    API-->>K: 401 + WWW-Authenticate: Bearer
    K->>API: POST /kvizovi + Authorization: Bearer qh_...
    API->>T: SHA-256 tokena postoji? račun aktivan?
    T->>DB: SELECT po hashu
    alt uloga korisnik
        API-->>K: 403
    end
    API->>API: Content-Type JSON? tijelo do 1 MB? JSON Schema?
    alt neispravni podaci
        API-->>K: 400 + popis grešaka po poljima
    else ispravno
        API->>DB: INSERT (uvijek nacrt)
        API-->>K: 201 + Location: /api/v1/kvizovi/12
    end
```

Token izrađuje kreator ili administrator na profilu. Prikazuje se samo jednom, a u bazi se čuva samo njegov SHA-256 hash. Detalji su u [API.md](API.md).

## 16. Uvoz pitanja iz Open Trivia DB

```mermaid
sequenceDiagram
    autonumber
    actor R as Kreator
    participant C as TriviaImportController
    participant O as OpenTriviaClient
    participant S as opentdb.com
    R->>C: otvori Uvoz (vlastiti kviz)
    C->>O: kategorije
    alt u predmemoriji mlađoj od 24 h
        O-->>C: spremljene kategorije + vrijeme dohvata
    else
        O->>S: GET /api_category.php (timeout 8 s)
        S-->>O: popis kategorija
    end
    R->>C: broj (1-20), kategorija, težina
    C->>O: questions(...)
    O->>O: prošlo 5 s od zadnjeg zahtjeva? (ograničenje servisa)
    O->>S: GET /api.php?amount=...
    alt timeout, mrežna greška, HTTP greška, kriv JSON
        O-->>R: 502 + razumljiva poruka, zapis u storage/logs/app.log
    else ispravno
        O-->>C: pitanja (provjerena polja, dekodiran tekst)
        C->>C: spremi u jednoj transakciji kao NEODOBRENA, preskoči duplikate
        C-->>R: „Uvezeno pitanja: N. Pregledajte ih i odobrite prije objave.”
    end
```

---

## 17. Što se može događati po ulogama

### Posjetitelj (nije prijavljen)

| Radnja | Što se dogodi |
|---|---|
| Otvori početnu, kvizove, novosti | vidi samo **objavljene** kvizove i novosti, kviz dana i rang liste |
| Pretraži ili filtrira kvizove/novosti | rezultati sa straničenjem; bez rezultata poruka „Nema rezultata” |
| Otvori nacrt ili povučen kviz izravnom adresom | **404** |
| Klikne „Rješavaj”, otvori profil, prijatelje, administraciju | preusmjerenje na **/prijava** s porukom |
| Registrira se | dobiva ulogu **korisnik** i odmah je prijavljen; neispravan unos daje poruke uz polja |
| Prijavi se s krivom lozinkom ili nepostojećim e-mailom | ista poruka „Neispravan e-mail ili lozinka.” |
| Prijavi se deaktiviranim računom | poruka da je račun deaktiviran |
| Koristi API bez tokena | GET radi (samo objavljeno), POST/PATCH/DELETE vraćaju **401** |

### Korisnik

| Radnja | Što se dogodi |
|---|---|
| Rješava kviz | samo objavljen, u razdoblju dostupnosti i s odobrenim pitanjima; inače poruka |
| Ponovno rješava kviz s oznakom „Samo jedan pokušaj” | ne može: umjesto gumba vidi poruku i poveznicu na svoj rezultat |
| Uključi „Prijatelji prvo” na popisu kvizova | kvizovi prijatelja su na vrhu (oznaka „Od prijatelja”), zatim ostali, po odabranom redoslijedu |
| Prekorači vremensko ograničenje | nakon 10 s tolerancije pokušaj se boduje s 0 bodova |
| Otvori tuđi rezultat (`/pokusaji/{id}/rezultat`) | **403** |
| Ocijeni kviz | samo ako ga je riješio; 1-5, jedna ocjena po kvizu (nova zamjenjuje staru); može obrisati svoju |
| Šalje zahtjev za prijateljstvo | primatelj dobiva obavijest; ako je primatelj već njemu poslao zahtjev, odmah postaju prijatelji |
| Izazove prijatelja | samo prijatelja i samo za kviz koji je sam riješio; kod kviza s jednim pokušajem ne može izazvati prijatelja koji ga je već riješio; prijatelj dobiva obavijest |
| Dobije izazov | može ga odbiti ili riješiti kviz; izazivač dobiva ishod |
| Pošalje zahtjev za kreatora | jedan na čekanju; nakon odluke administratora dobiva obavijest |
| Otvori administraciju ili CMS kvizova | **403** |
| Pokuša promijeniti svoju ulogu ili tuđe podatke | poslužitelj to ne dopušta (uloga se mijenja samo u administraciji) |
| Bude deaktiviran dok je prijavljen | na sljedećem kliku postaje posjetitelj |

### Kreator (urednik)

| Radnja | Što se dogodi |
|---|---|
| Stvori kviz | uvijek nacrt; pitanja može upisati odmah na obrascu ili kasnije; neobavezno uključi „Kviz se može riješiti samo jednom” |
| Doda pitanje ručno | zadano odobreno (kreator ga je sam napisao) |
| Uveze pitanja iz Open Trivia DB | pitanja su na engleskom i **neodobrena**; kvar servisa daje razumljivu poruku |
| Objavi kviz | samo ako ima barem jedno pitanje i sva su odobrena; prijatelji dobivaju obavijest (prvi put) |
| Povuče kviz | nestaje iz javnog prikaza i API-ja (404) |
| Obriše kviz | nakon potvrde; brišu se i pitanja, pokušaji, ocjene i izazovi |
| Otvori ili mijenja **tuđi** kviz (web ili API) | **403** |
| Predloži kviz za kviz dana | samo objavljen vlastiti kviz; administratori dobivaju obavijest |
| Izradi API token | prikazuje se jednom; s njim radi POST/PATCH/DELETE samo na vlastitim kvizovima |
| Bude vraćen u ulogu korisnika | gubi pristup CMS-u; kvizovi ostaju; token više ne može mijenjati podatke (403) |

### Administrator

| Radnja | Što se dogodi |
|---|---|
| Upravlja svim kvizovima | sve što i kreator, ali za sve kvizove |
| Mijenja ulogu korisnika | ne može sebi; promjena korisnik → kreator šalje obavijest |
| Deaktivira korisnika | ne može sebe; korisnik i njegovi API tokeni odmah gube pristup |
| Odobri ili odbije zahtjev za kreatora | korisnik dobiva obavijest; kod odobrenja i njegovi prijatelji |
| Obriše kategoriju | moguće samo ako nema nijedan kviz (inače poruka); novosti te kategorije ostaju bez kategorije |
| Piše novosti | nacrt ili objava; povlačenje vraća u nacrt |
| Postavi kviz dana | iz prijedloga (kreator dobiva obavijest) ili ručno; samo za danas ili budući dan |
| Obriše tuđu ocjenu | moderiranje komentara |
| Pregleda statistiku | brojke, rješavanja po danima, točnost po kategorijama |

## 18. Rubni slučajevi i poznata ograničenja

Ponašanja koja je dobro znati (provjereno u kodu):

- Odobrenje pitanja može se ukloniti i kad je kviz objavljen. Kviz ostaje objavljen, a u rješavanju se prikazuju samo odobrena pitanja. Ako ne ostane nijedno, rješavanje javlja da kviz nema odobrenih pitanja.
- Razdoblje dostupnosti provjerava se pri **početku** rješavanja. Pokušaj započet prije isteka može se predati i nakon kraja razdoblja.
- Kviz se može „povući” i dok je nacrt; tada je samo označen kao povučen.
- Ponovna objava povučenog kviza ne šalje obavijest prijateljima (šalje se samo pri prvoj objavi).
- Izazivač ne može sam otkazati izazov; uklanjanje prijatelja ne zatvara izazove na čekanju.
- Prijava nema ograničenje broja pokušaja, a e-mail se ne potvrđuje porukom.
- Uvoz iz Open Trivia DB podržava samo kategorije servisa i engleski jezik (vidi README, „Ograničenja i moguće nadogradnje”).
