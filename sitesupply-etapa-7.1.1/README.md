# SiteSupply – Aprovizionare șantiere (Etapa 7: email, inbox automat, reamintiri, push, backup · online pe Hostico)

Acest pachet conține codul aplicației sub forma unui „overlay” peste un proiect Laravel 12 curat,
plus scripturi care fac totul automat: creează proiectul, instalează pachetele, copiază codul,
pregătesc baza de date demo, compilează interfața și rulează testele.

## Ce îți trebuie

- PHP 8.3+ (cu extensiile `pdo_sqlite`, `mbstring`, `intl`, `zip`, `gd`, `fileinfo`), Composer 2, Node.js 20+
  (în Laragon: meniu → PHP → Extensions, bifează `gd`, `zip`, `fileinfo` dacă lipsesc)
- Cel mai simplu pe Windows / macOS: **Laravel Herd** (herd.laravel.com) – le are pe toate

## Instalare (prima dată)

Dezarhivează zip-ul, deschide folderul în VS Code, apoi în terminal:

**macOS / Linux / Git Bash:**
```bash
bash install.sh
```

**Windows PowerShell:**
```powershell
powershell -ExecutionPolicy Bypass -File install.ps1
```

Proiectul se creează în folderul `sitesupply/` de lângă scripturi. Alt folder: `bash install.sh ../alt-folder`
sau `install.ps1 -Dir ..\alt-folder`.

## Pornire

```bash
cd sitesupply
php artisan serve        # terminal 1 → http://localhost:8000
npm run dev              # terminal 2 → recompilează CSS/JS la fiecare modificare
```

Pe macOS / Linux poți folosi și `composer run dev` (pornește tot într-un singur terminal).
Cu Herd: adaugă folderul în Herd și deschide `http://sitesupply.test`.

## Conturi demo (parola: `password`)

| Email | Rol | Ce vezi |
| --- | --- | --- |
| admin@demo.ro | Administrator firmă | tot: utilizatori, setări firmă, jurnal, design system |
| aprovizionare@demo.ro | Aprovizionare | șantiere, comenzi, import, recepții, furnizori, produse |
| santier@demo.ro | Șef de șantier | doar șantierul „Bloc Militari”, recepții |
| contabilitate@demo.ro | Contabilitate | toate șantierele și comenzile (citire) |
| vizualizare@demo.ro | Vizualizare | toate șantierele și comenzile (citire) |
| admin@alt.ro | Administrator la **altă firmă** | doar datele firmei „Alt Constructor SRL” |

Emailurile (invitații, resetare parolă) nu se trimit local: apar în `storage/logs/laravel.log`.
Caută acolo linkul „Activează contul” ca să testezi o invitație.

## Actualizări (etapele următoare)

Fiecare etapă vine ca un zip nou cu aceeași structură. Dezarhivează-l peste folderul vechi și rulează
din nou `install.sh` / `install.ps1`: proiectul existent nu se recreează, doar se copiază codul nou și
se rulează migrările noi. Datele tale rămân. Pentru a reface baza de date demo: `bash install.sh sitesupply --fresh`.

Recomandare: fă `git init` și un commit după fiecare etapă, ca să vezi exact ce s-a schimbat.

## Checklist de testare – Etapa 7 (automatizări)

- [ ] Comandă → „Trimite furnizorului” (local: emailul apare în `storage/logs/laravel.log`, cu PDF atașat); comanda devine „Trimisă”
- [ ] Setări firmă → „Reamintiri de confirmare”: salvează; `php artisan sitesupply:alerts` → „Comenzi neconfirmate semnalate …”
- [ ] Material → „Conversii de unități”: 1 palet = 40 sac; la recepție, avizul în paleți se transformă în saci
- [ ] Comandă nouă: alegi un material comandat înainte → apare ultimul preț; o linie fără preț → avertisment sub listă
- [ ] Profil → „Notificări pe acest telefon” → Activează → Test (doar pe https sau localhost, după `sitesupply:push-chei`)
- [ ] `php artisan sitesupply:backup` și `php artisan sitesupply:backup --lista`
- [ ] Pe server: `SITESUPPLY_INBOX=true`, `php artisan sitesupply:inbox`; trimite un email cu un Excel → apare în „Inbox”

## Checklist de testare – Etapa 6.6 (rapoarte și etape)

- [ ] Setări firmă → „Etape / tipuri de lucrări”: lista implicită; adaugi, redenumești, ordonezi, ascunzi
- [ ] Comandă nouă → „Etapă / lucrare”; import Excel Dedeman → liniile din secțiunile ELECTRICE / SANITARE / CANALIZARE primesc etapa
- [ ] Necesar pe șantier → câmpul „Etapă / lucrare”; bon de consum → „Etapă / lucrare”
- [ ] Meniu „Rapoarte” → Achiziții: perioadă, filtre, grafice, tabele; butoanele Excel și PDF
- [ ] „Situație șantier pe etape” → alegi șantierul → „Planificare etape” (perioadă + buget) → apar în tabel
- [ ] „Performanță furnizori”: procent la termen, întârziere medie
- [ ] `php artisan sitesupply:raport-lunar` → email cu PDF atașat la administratori

## Checklist de testare – Etapa 6.5 (stoc, consum, scule – module opționale)

- [ ] Setări firmă → „Module opționale”: pornești Stoc și consum (apoi Mutare, Retur și inventar, Scule)
- [ ] Șantier → tab „Stoc”: materialele recepționate apar cu stocul
- [ ] „Bon de consum” → lucrare (ex. Acoperiș) + cantități → stocul scade; „Anulează” pe document → revine
- [ ] Cantitate mai mare decât stocul → mesaj de eroare, nu se salvează
- [ ] „Mutare” pe alt șantier → scade aici, apare pe celălalt; „Retur” la furnizor; „Inventar” cu cantitatea numărată
- [ ] Meniu „Stoc și consum”: jurnal cu filtre, consum pe lucrări, Export Excel
- [ ] Meniu „Scule”: sculă nouă → „Dă în folosință” (cine, șantier) → „Returnată”
- [ ] Oprești modulele → dispar din meniu și de pe șantier; le repornești → datele sunt tot acolo

## Checklist de testare – Etapa 6 (planificare)

**Calendar** (meniu „Planificare”; pe telefon: „Mai mult” → Planificare)
- [ ] Vizualizarea **Agendă**: Întârziate · Azi · Mâine · Săptămâna aceasta · Următoarele 2 săptămâni
- [ ] Apar 4 tipuri: **De comandat** (data necesară minus timpul de livrare), **Livrări așteptate** (termen confirmat sau data necesară de pe comandă),
      **Necesar pe șantier**, **Mementouri**; le pornești / oprești din bulinele de deasupra; filtru pe șantier
- [ ] Vizualizarea **Lună**: ← / → / Azi; click pe o zi → lista zilei + „Memento în această zi”
- [ ] Datele demo: BCA pe Otopeni (necesar în 3 zile, livrare 7 zile) apare la **Întârziate** „Comandă: BCA …”
- [ ] Click pe „De comandat” → se deschide șantierul filtrat pe „De comandat” → bifezi → „Comandă selecția” → evenimentul dispare din calendar
- [ ] „Memento nou”: ce trebuie făcut, data, pentru cine, șantier, detalii → apare în agendă; ✓ = rezolvat, creion = editare / ștergere

**Timp de livrare**
- [ ] Materiale → Editează → „Timp de livrare (zile)”; Furnizori → Editează → „Timp de livrare (zile)”
- [ ] Pe șantier, coloana „De comandat” arată „comandă până la …” (roșu dacă a trecut)
- [ ] Fără timp de livrare se folosesc 3 zile (`SITESUPPLY_LEAD_TIME` în `.env`)

**Atenționări automate**
- [ ] Clopoțelul din meniu (sus) arată numărul de atenționări necitite; click pe una → te duce la comandă / șantier
- [ ] „Toate atenționările” → pagina cu istoricul; „Marchează toate citite”
- [ ] Dashboard: cardul „De făcut în aprovizionare” (întârziate, azi, mâine, săptămâna aceasta)
- [ ] Profilul meu → „Email zilnic de aprovizionare” (pornit / oprit)
- [ ] Rulezi manual verificarea: `php artisan sitesupply:alerts` → emailul de rezumat apare în `storage/logs/laravel.log`
      (`php artisan sitesupply:alerts --fara-email` = doar clopoțelul). O situație deja semnalată nu se mai repetă în clopoțel.

**Rulare automată în fiecare dimineață** (ora din `SITESUPPLY_ALERTS_AT`, implicit 07:00):
- local, pe Windows / Laragon: lași deschis un terminal cu `php artisan schedule:work`
- pe server (la urcarea online): un cron `* * * * * cd /cale/proiect && php artisan schedule:run >> /dev/null 2>&1`
- emailurile reale: completezi `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` în `.env`

## Checklist de testare – Etapa 5

**Baza de date de materiale** (meniu „Materiale”)
- [ ] Căutare după denumire / cod / categorie / specificații; filtru pe categorie și activ / inactiv
- [ ] Click pe capul de coloană → sortare (Cod, Denumire, Categorie, UM, Preț ref., Comenzi); încă un click → invers
- [ ] „Material nou” / „Editează” / „Duplică”: preț de referință, categorie (cu sugestii), specificații
- [ ] „Export Excel” (cu filtrele aplicate) → modifici → „Import Excel” → materialele existente se actualizează, cele noi se adaugă

**Comenzi**
- [ ] La „Comandă nouă”, câmpul de produs are căutare: scrii „cim” → apar materialele potrivite; săgeți + Enter
- [ ] La alegerea materialului se completează automat UM și prețul de referință
- [ ] Pe comandă: „Export” → **PDF** (de trimis furnizorului: date firmă, furnizor, adresă de livrare, linii, total, semnătură) sau **Excel**
- [ ] Importul comenzilor din Excel: Comenzi → „Import Excel” (exista deja)

**Facturi XML** (meniu „Facturi”)
- [ ] „Încarcă facturi XML” → alegi unul sau mai multe fișiere .xml sau .zip descărcate din SPV
  (de test: `exemple\factura-dedeman.xml` din acest pachet – înlocuiește în fișier `CMD-2026-0001` cu numărul comenzii tale Dedeman dacă diferă)
- [ ] Datele demo conțin deja factura DED-F-889911: cimentul apare „Facturat mai mult decât s-a recepționat” (100 vs 80), adezivul facturat înainte de livrare și la alt preț
- [ ] Pe factură, fiecare linie: Facturat · Comandat · Recepționat · Facturat total · Verificare
- [ ] O linie nepotrivită → alegi linia de comandă din listă → se ține minte pentru facturile următoare
- [ ] Recepționezi restul de ciment → redeschizi factura → diferența dispare
- [ ] Pe comandă: coloana „Facturat” și lista „Facturi pe această comandă”

## Checklist de testare – Etapa 4 (necesar de materiale)

Pe fiecare șantier, tabul **Situație materiale** arată pentru fiecare material:
**Necesar → Comandat → Recepționat → De comandat → De recepționat → Așteptat**.

- [ ] Deschide „Bloc Militari”: ciment Necesar 300 · Comandat 100 · Recepționat 80 · **De comandat 200** · **De recepționat 20**
- [ ] Filtrele „De comandat / De recepționat / Complete” arată doar materialele respective
- [ ] „Adaugă în necesar”: alegi materialul (sau „+ Material nou”), cantitatea, data până la care e nevoie pe șantier
- [ ] Creionul de pe un rând → modifici sau scoți materialul din necesar
- [ ] „Import necesar”: încarci lista de cantități din Excel (deviz) → coloanele se recunosc → „Salvează necesarul”
- [ ] La un al doilea import alegi „Înlocuiește cantitățile” (deviz actualizat) sau „Adaugă la necesar” (lucrări suplimentare)
- [ ] Bifezi materialele de comandat (sau „Bifează tot ce e de comandat”) → „Comandă selecția” → formularul de comandă vine precompletat cu cantitățile rămase și data necesară → alegi furnizorul → salvezi; „De comandat” scade la 0
- [ ] Un material comandat dar neprevăzut apare marcat „comandat în afara necesarului”, cu butonul „+ necesar”
- [ ] Coloana „Așteptat”: termenul confirmat de furnizor (sau data necesară de pe comandă); roșu dacă e risc de întârziere
- [ ] Pe telefon: fiecare material ca un card cu cele 6 valori

## Citirea automată a avizelor (OCR)

Implicit aplicația rulează în **mod demo** (`SITESUPPLY_OCR_DRIVER=demo` în `.env`): „citirea” avizului e simulată din
comenzile deschise ale șantierului, ca să poți testa tot fluxul fără cont Azure.

**Recomandat – Claude Haiku (cel mai ieftin, citește și corecturile de mână):**
1. Cont pe https://console.anthropic.com → Billing (încarci câțiva dolari) → API Keys → „Create key”.
2. În `.env` (pe server):
   ```
   SITESUPPLY_OCR_DRIVER=claude
   ANTHROPIC_API_KEY=sk-ant-...
   ```
3. `php artisan optimize`, apoi verificare: `php artisan sitesupply:ocr-test` (citește ultima poză de aviz încărcată). De acum, la „Recepție din poză” cantitățile vin precompletate; rândurile cu corecturi de mână
   sau „LIPSĂ” apar marcate pentru verificare.

**Alternativ – Google Gemini Flash:** cheie de la https://aistudio.google.com → `SITESUPPLY_OCR_DRIVER=gemini` și `GEMINI_API_KEY=...`.

Pentru citire cu **Azure AI Document Intelligence** (OCR clasic, fără corecturile de mână):
1. În portalul Azure creezi o resursă „Document Intelligence” (planul gratuit F0 are 500 de pagini/lună).
2. Din „Keys and Endpoint” copiezi endpoint-ul și o cheie în `.env`:
   ```
   SITESUPPLY_OCR_DRIVER=azure
   AZURE_DI_ENDPOINT=https://numele-resursei.cognitiveservices.azure.com
   AZURE_DI_KEY=cheia-ta
   ```
3. `php artisan config:clear`

`SITESUPPLY_OCR_DRIVER=none` dezactivează OCR-ul: poza se atașează, cantitățile se completează manual.

**Laragon – limita de upload:** meniu → PHP → php.ini → `upload_max_filesize = 20M` și `post_max_size = 25M`, apoi Reload.
(Pozele mari sunt oricum micșorate în telefon înainte de trimitere.)

**Coada:** local se folosește `QUEUE_CONNECTION=sync` (citirea se face imediat). În producție: `database`/`redis` + `php artisan queue:work`.

## Checklist de testare – Etapa 3 (recepție din poză)

- [ ] Pe un șantier: „Recepție din poză” → fotografiezi / alegi o poză → „Trimite avizul”
- [ ] Ecranul de verificare: poza în stânga, cantitățile precompletate în dreapta; o linie e evidențiată „Citire nesigură” (în modul demo)
- [ ] Corectezi o cantitate → „Confirm recepția” → situația șantierului se actualizează, poza e atașată recepției („Vezi avizul”)
- [ ] Furnizorul greșit? Îl schimbi din listă și liniile se recalculează
- [ ] Fără semnal: DevTools → Network → Offline → fotografiezi → mesaj „salvată pe telefon”; revii Online → avizul apare în „Avize în lucru”
- [ ] Recepții → „Avize fotografiate, în lucru”: ciornele neconfirmate
- [ ] Setări firmă → „Citire automată avize”: serviciul folosit și paginile procesate luna aceasta
- [ ] Pe telefon (375 px): butonul „Recepție” de pe șantier deschide direct camera

## Checklist de testare – Etapa 2 (confirmări furnizor)

Datele demo (cu `-Fresh`) includ catalogul Dedeman (coduri, EAN, o conversie palet → saci) și o confirmare pe prima comandă.

**Catalog de echivalențe**
- [ ] Furnizori → Dedeman → tab „Catalog echivalențe”: vezi codurile Dedeman legate de produsele tale
- [ ] „Echivalență nouă”: alegi produsul, completezi codul furnizorului / EAN / denumirea, eventual conversia (1 palet = 48 saci)

**Confirmare manuală**
- [ ] Pe o comandă trimisă: „Confirmare furnizor” → „Completează manual” → cantități și termene → „Salvează confirmarea”
- [ ] O cantitate mai mică → „Confirmat parțial”; 0 → „Indisponibil”
- [ ] Un termen după data necesară → banner roșu „Riscuri” pe comandă, „confirmat … · risc” pe șantier, listă „Riscuri de întârziere” pe dashboard

**Import confirmare din Excel**
- [ ] Pe comanda CMD-…-0001 (Bloc Militari / Dedeman): „Confirmare furnizor” → „Importă din Excel” → fișierul `exemple/confirmare-dedeman.csv` din acest pachet
- [ ] Rândul cu codul Dedeman 1005234 se potrivește automat („cod furnizor”), rândul 456 după codul intern, adezivul ca „denumire asemănătoare” (de verificat)
- [ ] După „Aplică confirmarea”, codul 9998877 apare în catalogul Dedeman ca „învățat”; la următorul import se potrivește automat
- [ ] Un fișier doar cu „Cod” și „Termen” marchează liniile ca „Confirmat” integral, cu termenul din fișier

## Checklist de testare – Etapa 1 (fluxul de aprovizionare)

Datele demo (cu `-Fresh` / `--fresh`) conțin deja 2 șantiere, 3 furnizori, 8 produse, 4 comenzi și 4 recepții.

**Șantier → comandă → recepție → situație**
- [ ] Șantiere → „Șantier nou” → completezi denumirea și beneficiarul → apare în listă
- [ ] Furnizori → „Furnizor nou” (ex. Dedeman)
- [ ] Comenzi → „Comandă nouă” → alegi șantierul și furnizorul → adaugi linii (butonul „+” de lângă produs creează un produs nou) → „Salvează și marchează trimisă”
- [ ] Pe comandă: „Recepție nouă” → nr. aviz → cantitate parțială pe o linie (ex. 50 din 100) → „Confirmă recepția”
- [ ] Pe șantier, tab „Situație materiale”: Comandat 100 / Livrat 50 / Rest 50, comanda devine „Livrată parțial”
- [ ] Încă o recepție cu restul → linia devine „Complet”, comanda „Livrată integral”
- [ ] Ștergerea unei recepții (din pagina avizului) readuce cantitățile la „de livrat”
- [ ] O linie cu data necesară depășită apare la „Întârzieri” pe dashboard

**Import Excel**
- [ ] Comenzi → „Import Excel” → „Descarcă modelul Excel” → îl imporți: coloanele se recunosc automat
- [ ] Încearcă și un Excel real de-al tău: corectezi coloanele dacă e nevoie → „Verifică liniile” → „Creează comanda”
- [ ] Produsele necunoscute se adaugă în catalog (Produse); la al doilea import de la același furnizor maparea e reținută

**Roluri și telefon**
- [ ] Ca santier@demo.ro vezi doar „Bloc Militari” și poți face recepții, dar nu poți crea comenzi
- [ ] Pe telefon (375 px): butonul „Recepție” fix jos; poți fotografia avizul; câmpurile de cantitate acceptă virgulă (40,5)

## Checklist de testare – Etapa 0

**Autentificare**
- [ ] Login cu admin@demo.ro funcționează; parolă greșită dă eroare în română
- [ ] După 5 încercări greșite apare mesajul de blocare temporară
- [ ] „Am uitat parola” → linkul apare în `storage/logs/laravel.log` → setezi parolă nouă
- [ ] Deconectarea funcționează (desktop: jos în meniul lateral; telefon: „Mai mult”)

**Utilizatori (admin)**
- [ ] Invită un utilizator → apare cu status „Invitat”; linkul din log activează contul
- [ ] Editează rolul și dezactivează un utilizator → acesta nu mai poate intra
- [ ] Nu îți poți schimba propriul rol și nu te poți dezactiva
- [ ] Căutarea și filtrul pe rol funcționează

**Izolare între firme**
- [ ] Ca admin@alt.ro nu vezi niciun utilizator sau eveniment din „Construcții Demo SRL”

**Roluri**
- [ ] Ca santier@demo.ro nu vezi „Utilizatori” / „Setări firmă” / „Jurnal”; accesul direct la `/utilizatori` dă 403

**Jurnal**
- [ ] Orice modificare de utilizator sau de date firmă apare în „Jurnal”, cu autorul și valorile vechi/noi

**Responsive** (Chrome DevTools → Toggle device toolbar)
- [ ] 375 px (telefon): bară de navigare jos, liste ca și carduri, buton „Invită” fix jos, ferestrele urcă de jos
- [ ] 768 px (tabletă): meniu lateral restrâns la iconițe, tabele
- [ ] 1440 px (desktop): meniu lateral complet
- [ ] Pagina „Design system” (`/ui`) arată toate componentele corect la toate lățimile

**PWA**
- [ ] Chrome: iconița de instalare din bara de adrese; pe telefon (prin HTTPS) „Adaugă pe ecranul principal”
- [ ] DevTools → Application → Manifest fără erori; Service Worker activ
- [ ] DevTools → Network → Offline, apoi reîncarcă → apare pagina „Nu există conexiune”

**Calitate**
- [ ] `php artisan test` – toate testele trec
- [ ] `vendor/bin/pint --test` și `vendor/bin/phpstan analyse` – fără erori

## Comenzi utile

```bash
php artisan sitesupply:create-tenant      # creează o firmă nouă + administrator (și în producție)
php artisan migrate:fresh --seed          # reface baza de date demo
php artisan test                          # rulează testele
vendor/bin/pint                           # formatează codul
```

## Structura codului

```
app/
  Models/User.php                 utilizator (aparține unei firme, are un rol)
  Shared/
    Tenancy/                      CurrentTenant, TenantScope, BelongsToTenant (izolare automată)
    Audit/                        Auditable (trait) + AuditLog (jurnal)
    Http/Middleware/              SetCurrentTenant
    Providers/                    ModuleServiceProvider (bază pentru module), SharedServiceProvider
  Modules/
    Tenancy/                      firme, utilizatori, roluri, autentificare, setări, jurnal
    Sites/                        șantiere, acces pe șantier, situația materialelor
    Suppliers/                    furnizori, catalog de echivalențe, motor de potrivire (Matching/)
    Catalog/                      produse, unități de măsură
    Orders/                       comenzi, linii, confirmări furnizor, importuri Excel (Import/), numerotare
    Deliveries/                   recepții (avize), recalculare status comenzi
    Reporting/                    dashboard
resources/views/
  layouts/                        app (cu meniu responsive), guest
  components/                     design system: button, input, select, toggle, card, modal,
                                  data-table, stat-card, status-badge, quantity-progress,
                                  file-upload, empty-state, page-header, fab, toasts, icon
public/                           manifest.webmanifest, sw.js, icons/
tests/Feature/                    autentificare, izolare firme, utilizatori, roluri
```

**Regula pentru orice model de business nou:** adaugă `use BelongsToTenant;` (și `use Auditable;` dacă
modificările trebuie urmărite), o coloană `tenant_id` în migrare și un test în `TenantIsolationTest`.
