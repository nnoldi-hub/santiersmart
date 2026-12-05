# Changelog

## Etapa 7.1.1 – corectură (2026-12-05)

- Activarea notificărilor push pe telefon dădea eroare 500 (abonamentul nu se salva)

## Etapa 7.1 – Scurtături pe telefon (2026-12-05)

- Buton rotund **„+”** în mijlocul barei de jos: Recepție din poză, Import comandă Excel, Comandă nouă, Recepție manuală,
  Factură XML, Inbox, Stoc (dacă e pornit), Planificare – doar ce are voie utilizatorul
- Dashboard pe telefon: primele 4 scurtături ca plăci mari, sus
- Butoanele din antetul paginilor (ex. „Import Excel” / „Comandă nouă” la Comenzi) se văd și pe telefon, mari, pe toată lățimea
  (înainte erau ascunse și rămânea doar butonul plutitor)
- Scurtătura „Factură XML” deschide direct fereastra de încărcare (`/facturi?incarca=1`)
- Ajutor: „Scurtături: butonul + din bara de jos”

## Etapa 7.0 – Automatizări: email, inbox, reamintiri, push, backup (2026-12-04)

### Adăugat
- **„Trimite furnizorului”** pe comandă: email cu comanda PDF atașată (CC, subiect și mesaj editabile);
  ciorna devine „Trimisă”, se vede când și cui s-a trimis, „Retrimite furnizorului”; Reply-To = adresa inboxului
- **Inbox automat** (meniu „Inbox”, `php artisan sitesupply:inbox`, cron la 10 minute): citește căsuța de aprovizionare prin IMAP
  - facturi XML / ZIP → importate direct la Facturi
  - poze / PDF de aviz cu numărul comenzii în subiect sau text → ciornă de recepție pe șantierul comenzii
  - Excel → „Confirmare” (la comanda recunoscută) sau „Comandă nouă”, fișierul e deja încărcat în import
  - furnizorul recunoscut după email / domeniu; atenționare la clopoțel pentru fiecare email nou; fără dubluri
  - fără pachete PHP noi (conexiune IMAP și citire MIME proprii)
- **Reamintiri comenzi neconfirmate** (Setări firmă): după N zile, de cel mult M ori – atenționare la clopoțel și, opțional,
  email automat către furnizor cu comanda atașată din nou (rulează odată cu atenționările de dimineață)
- **Conversii de unități**: tonă ↔ kg, mc ↔ litri implicit; pe material (1 palet = 40 saci, 1 sac = 40 kg); folosite la recepție
- **Prețuri**: pe comandă se propune ultimul preț plătit (la același furnizor, apoi la oricare), altfel prețul de referință;
  liniile fără preț sunt semnalate; factura XML completează prețul lipsă de pe comandă; rapoartele arată câte linii n-au preț
- **Notificări push pe telefon** (Profil → „Notificări pe acest telefon”): aceleași atenționări ca la clopoțel;
  chei cu `php artisan sitesupply:push-chei`; fără pachete noi (Web Push implementat cu OpenSSL)
- **Backup zilnic** al bazei de date: `php artisan sitesupply:backup` (cron la 2 noaptea), copii `.sql.gz` în
  `storage/app/backups`, păstrate 30 de zile (`SITESUPPLY_BACKUP_DAYS`); `--lista` arată copiile
- Ajutor: secțiuni noi (trimitere pe email, reamintiri, inbox, conversii, notificări pe telefon)
- `sitesupply:goleste` șterge și documentele din inbox (și conversiile, cu `--tot`)

## Etapa 6.7.3 – Ajutor actualizat (2026-12-04)

- Pagina „Ajutor” rescrisă după aplicația de acum: citirea automată a avizelor (furnizor după CUI, corecturi de mână, „LIPSĂ”),
  marfa fără comandă precompletată, etape pe comenzi / necesar / consum, rapoarte și raport lunar, stoc și scule,
  schimbare email / ștergere utilizator, link de invitație, profil, dashboard, probleme frecvente noi (404, aviz necitit)

## Etapa 6.7 – Citire avize cu AI (mai ieftin) (2026-12-04)

### Adăugat
- Citirea avizelor cu model AI cu vedere: `SITESUPPLY_OCR_DRIVER=claude` (Claude Haiku, implicit) sau `gemini` (Gemini Flash)
  - întoarce direct furnizor, CUI, număr, dată și rândurile (cod, denumire, cantitate, UM)
  - înțelege corecturile scrise de mână: cantitatea rescrisă și „LIPSĂ” (cantitate 0); aceste rânduri apar marcate pentru verificare
  - pozele mari se micșorează înainte de trimitere (cost și timp mai mici); PDF-urile se trimit ca atare
- Setări firmă: explicații pentru alegerea serviciului de citire
- Avizul citit găsește furnizorul după CUI / nume chiar dacă nu are comenzi deschise pe șantier
- Rândurile de pe aviz fără comandă intră automat la „Marfă fără comandă”, cu materialul din catalog găsit după cod
  (rândurile „LIPSĂ” se sar; descrierea fără mențiunea de corectură)
- `php artisan sitesupply:ocr-test` – verifică din terminal citirea (implicit ultima poză de aviz încărcată în aplicație)

## Etapa 6.6 – Rapoarte și etape de lucrări (2026-12-03)

### Adăugat
- **Etape / tipuri de lucrări** (Setări firmă): Fundație, Acoperiș, Instalații electrice, Canalizare, Exterior … (editabile)
  - pe comandă (câmp „Etapă / lucrare”; liniile o moștenesc), pe necesar, pe bonurile de consum
  - la importul din Excel, secțiunile fișierului (ELECTRICE, SANITARE, CANALIZARE …) se potrivesc automat cu etapele
- **Rapoarte** (meniu „Rapoarte”), pe perioadă, cu filtre pe șantier, etapă, furnizor, grafice, export Excel și PDF:
  - Achiziții: comandat / livrat / facturat pe furnizori, etape, șantiere, luni, categorii
  - Situație șantier pe etape: necesar, comandat, livrat, acoperire, întârzieri, materiale; planificare etape (perioadă + buget)
  - Performanță furnizori: % confirmări, % livrări la termen, întârziere medie, livrări în tranșe
  - Consum pe etape (cu modulul de stoc)
- **Raport lunar pe email** pentru administratori (PDF atașat), în prima zi a lunii: `php artisan sitesupply:raport-lunar`

## Etapa 6.5 – Stoc, consum și scule (module opționale) (2026-12-03)

### Adăugat
- „Module opționale” în Setări firmă (implicit oprite; la oprire datele rămân):
  - **Stoc și consum**: tab „Stoc” pe fiecare șantier (recepționat − consumat ± mutat − retur ± inventar = stoc),
    **bon de consum** pe lucrări (acoperiș, electrică, canalizare … + zonă opțională), anulare document, meniu „Stoc și consum”
    cu jurnal, filtre (șantier, document, lucrare, perioadă), consum pe lucrări și export Excel
  - **Mutare între șantiere** (iese de pe un șantier, intră pe celălalt)
  - **Retur și inventar** (retur la furnizor; numărătoarea de pe teren corectează stocul)
  - **Scule și echipamente**: evidență, dare în folosință (cine, șantier, de când), returnare, mutare la altcineva, istoric
- Documentele de stoc le face Aprovizionarea (și administratorul); nu se poate consuma mai mult decât e pe stoc
- `sitesupply:goleste` șterge și mișcările de stoc / sculele date în folosință (cu `--tot` și sculele)

## Etapa 6.4 – Utilizatori: schimbare email și ștergere (2026-12-03)

### Adăugat
- Schimbarea emailului unui utilizator îi trimite automat invitație la adresa nouă; contul redevine „Invitat”,
  parola și sesiunile vechi nu mai sunt valabile (pentru refolosirea unui cont de test)
- Butonul „Șterge utilizatorul” (în fereastra de editare): contul dispare din listă, emailul devine liber,
  istoricul (comenzi, recepții, jurnal) rămâne. Nu se poate șterge propriul cont sau ultimul administrator.

## Etapa 6.3 – Recepție marfă fără comandă (2026-12-03)

### Adăugat
- „Marfă fără comandă” la recepție (manual și la verificarea avizului din poză): rânduri cu cod, denumire, cantitate, UM;
  la confirmare se creează automat materialele lipsă și o comandă „din aviz” (trimisă), apoi recepția.
  Rândurile de pe aviz nerecunoscute se pot prelua cu un click. Codurile se învață pentru furnizor.
- La „Marfă fără comandă”, câmpul de denumire caută în materiale: întâi cele comandate deja la furnizor, apoi tot catalogul;
  alegerea completează codul, denumirea și UM
- Pagina „Ajutor” (meniu → Ajutor): ghiduri pas cu pas pe teme, căutare, marcaj „pentru tine” după rolul utilizatorului
- Utilizatori: butonul „Link invitație” (copiază linkul de activare / trimite pe WhatsApp); dacă emailul nu poate fi trimis,
  linkul apare automat în loc de eroare 500. Emailul zilnic eșuat nu mai oprește atenționările.
- La recepție apar toți furnizorii activi (întâi cei cu comenzi deschise pe șantier), nu doar cei cu comenzi.

## Etapa 6.2 – Încărcare fișiere fără blocaje (2026-12-03)

### Reparat
- Încărcarea fișierelor rămânea blocată pe Hostico (butonul „Continuă” nu se mai activa): upload-ul temporar Livewire
  e înlocuit cu încărcare proprie (`/fisiere/incarca`) cu bară de progres și mesaj de eroare clar.
  Se aplică la: import comenzi, confirmări furnizor, necesar, materiale, facturi XML, poza avizului la recepție.
- Butonul „Continuă” / „Încarcă” din importuri nu făcea nimic: acțiunea se numea `upload`, nume rezervat în browser
  de Livewire pentru încărcarea fișierelor (`$wire.upload`). Redenumită `analyze`.
- Redirecționare automată http → https (cookie-urile de sesiune funcționează doar pe https)

## Etapa 6.1 – Online pe Hostico + import liste Dedeman (2026-12-03)

### Adăugat
- Urcare pe GitHub (`deploy/publica-github.ps1`) și actualizare pe server (`deploy/server-deploy.sh`), ghid `DEPLOY-HOSTICO.md`
- Import comenzi: codul din fața denumirii („(6003856) PREZON …”) e recunoscut ca cod de produs;
  titlurile de secțiune („SANITARE”, „CANALIZARE”) devin categoria materialelor noi, nu mai apar ca erori;
  materialele noi primesc prețul din fișier ca preț de referință

### Reparat
- Ora aplicației: Europe/Bucharest (era UTC)
- `public/.htaccess` fără `Options` (eroare 500 pe Hostico); scriptul de server ocolește funcțiile PHP dezactivate pentru Composer

## Etapa 6 – Planificare, mementouri, atenționări (2026-12-03)

### Adăugat
- Calendar de planificare (agendă + lună): ce trebuie comandat și până când, livrări așteptate, necesar pe șantier, mementouri; filtre pe șantier și tip
- „Comandă până la” = data necesară minus timpul de livrare (pe material, altfel implicit); afișat și în situația materialelor
- Timp de livrare pe material și pe furnizor (estimarea livrării când furnizorul nu a confirmat)
- Mementouri manuale (dată, șantier, persoană, detalii, rezolvat)
- Verificare zilnică automată `sitesupply:alerts` (programată la 07:00): de comandat, livrări azi / mâine, livrări întârziate, mementouri
- Clopoțel cu atenționări în meniu + pagina „Atenționări”; fiecare situație e semnalată o singură dată
- Email zilnic de rezumat (se poate opri din „Profilul meu”)
- Dashboard: cardul „De făcut în aprovizionare”

## Etapa 5 – Materiale, facturi XML, export comenzi (2026-12-03)

### Adăugat
- Baza de date de materiale: căutare (denumire, cod, categorie, specificații), filtre, sortare pe coloane, paginare 25/50/100, preț de referință, specificații, duplicare
- Import / export materiale din / în Excel (actualizare după cod sau denumire)
- Alegere material cu căutare în formularul de comandă; UM și prețul de referință se completează automat
- Export comandă în PDF (document de trimis furnizorului) și Excel
- Facturi XML e-Factura (încărcare manuală XML / ZIP din SPV, fără conexiune ANAF): furnizor după CUI, comandă după referință,
  potrivirea liniilor, verificare facturat ↔ recepționat ↔ comandat ↔ preț, asociere manuală învățată, stornouri
- Pe comandă: coloana „Facturat” și lista facturilor
- Pachet nou: barryvdh/laravel-dompdf (PDF)


## Etapa 4 – Necesar de materiale pe șantier (2026-12-02)

### Adăugat
- Necesarul de materiale al șantierului (manual sau import din Excel, cu „înlocuiește” / „adaugă”)
- Situație materiale unificată: Necesar → Comandat → Recepționat → De comandat → De recepționat → Așteptat, cu filtre
- „Comandă din necesar”: bifezi materialele, formularul de comandă vine precompletat cu cantitățile rămase de comandat
- Semnalare materiale comandate în afara necesarului sau peste necesar
- Indicatori pe șantier: de comandat, de recepționat, întârzieri, valoare nelivrată

### Eliminat
- Modulul de facturi / e-Factura ANAF (nu face parte din aplicație)


## Etapa 3 – Recepție din poză / OCR (2026-12-02)

### Adăugat
- Ecran „Recepție din poză” gândit pentru telefon: cameră directă, micșorarea pozei înainte de trimitere
- Coadă offline (IndexedDB): pozele făcute fără semnal se trimit automat când revine conexiunea
- Interfața `DocumentExtractor` cu trei implementări: Azure AI Document Intelligence (REST v4.0), Demo, Fără OCR
- Ciorne de recepție (`delivery_drafts`) procesate în coadă (`ProcessDeliveryDraft`), cu reîncercări
- Propunere automată: furnizor (după CUI / denumire / unicul cu comenzi), număr, dată, linii potrivite pe comenzile deschise, conversie UM
- Ecran de verificare: poza alături, cantități precompletate, citiri nesigure evidențiate, alocare manuală a rândurilor nerecunoscute (învățată în catalogul furnizorului)
- Recepția se înregistrează doar la „Confirm recepția”, cu poza atașată
- Contor OCR pe firmă (avize și pagini procesate în luna curentă)


## Etapa 2 – Confirmări furnizor și catalog de echivalențe (2026-12-02)

### Adăugat
- Catalog de echivalențe per furnizor (cod furnizor, EAN, denumire la furnizor, UM și factor de conversie), pagină de furnizor
- Motor de potrivire în trepte: EAN → cod furnizor → cod intern → denumire → denumire asemănătoare (cu scor); învățare din alegerile manuale
- Confirmări furnizor: manual pe comandă sau import Excel cu potrivire pe liniile comenzii și conversie UM; istoric confirmări
- Statusuri de confirmare pe linie: Neconfirmat / Confirmat / Confirmat parțial / Indisponibil
- Riscuri: termen confirmat după data necesară, termen confirmat depășit, confirmare parțială – pe comandă, șantier și dashboard
- Importul de comenzi folosește și catalogul furnizorului
- Fișier exemplu `exemple/confirmare-dedeman.csv`


## Etapa 1 – Șantiere, comenzi, recepții (2026-12-02)

### Adăugat
- Șantiere: listă, creare/editare, responsabil, șefi de șantier cu acces, status; pagină de șantier cu situația materialelor (Comandat / Livrat / Rest), comenzi și recepții
- Furnizori și catalog de produse cu unități de măsură
- Comenzi: creare/editare cu linii (dată necesară pe șantier, preț), ciornă / trimisă, anulare, numerotare CMD-AAAA-NNNN
- Import comandă din Excel/CSV: detectare antet, mapare automată a coloanelor (salvată per furnizor), previzualizare, creare produse noi, model Excel descărcabil
- Recepții (avize): pe mai multe comenzi ale aceluiași furnizor, poză/PDF aviz, virgulă zecimală, „= rest”, ștergere cu recalculare
- Status comandă calculat automat: Trimisă → Livrată parțial → Livrată integral
- Dashboard cu date reale: comenzi deschise/complete, întârzieri, valoare nelivrată, ultimele recepții
- Date demo complete; teste pentru fluxul de aprovizionare, import și izolarea datelor

### Modificat
- Meniu: Șantiere, Comenzi, Recepții, Furnizori, Produse; administrarea mutată în secțiunea secundară
- Strict mode Eloquent: păstrate doar lazy loading și atribute ignorate (fără erori false în teste)


## Etapa 0 – Fundație (2026-12-02)

### Adăugat
- Arhitectură modulară: `app/Modules/*` cu `ModuleServiceProvider` (migrări, view-uri, rute, Livewire, comenzi)
- Multi-tenancy: `tenants`, `CurrentTenant`, `TenantScope` (mod strict), `BelongsToTenant`, middleware `SetCurrentTenant`
- Autentificare: login cu limită de încercări, resetare parolă, invitații pe email, deconectare automată la dezactivare
- Roluri: Administrator, Aprovizionare, Șef de șantier, Contabilitate, Vizualizare; permisiuni ca Gate-uri
- Utilizatori: listă, căutare, filtrare, invitare, editare rol, dezactivare, retrimitere invitație
- Setări firmă, profil utilizator (date + schimbare parolă)
- Jurnal de audit (`Auditable` + `audit_logs`) cu pagină de vizualizare
- Design system responsive (telefon / tabletă / desktop) + pagină demonstrativă `/ui`
- PWA: manifest, iconițe, service worker cu pagină offline, buton „Instalează aplicația”
- Comanda `sitesupply:create-tenant`
- Teste: autentificare, izolare între firme, gestionare utilizatori, roluri
- CI (GitHub Actions): Pint, PHPStan (Larastan), teste, build Vite
- Traduceri în română (validare, parole, paginare, emailuri)
