# SiteSupply – urcare online pe Hostico (prin GitHub)

Drumul codului:  **laptop (Laragon)** → `deploy\publica-github.ps1` → **GitHub** (nnoldi-hub/santiersmart) → `git pull` + `deploy/server-deploy.sh` → **Hostico**

Pe hosting nu rulează Node.js, așa că interfața (CSS/JS) se compilează pe laptop și se urcă gata făcută (`public/build`).
Pachetele PHP (`vendor`) NU se urcă: le instalează serverul cu Composer. Fișierul `.env` (parole) nu se urcă niciodată.

---

## 0. Înainte de toate: repository privat (recomandat)

Repository-ul e acum **public**: oricine poate vedea codul aplicației. Parolele nu ajung acolo (`.env` e exclus), dar
pentru o aplicație de firmă e mai bine privat: GitHub → santiersmart → Settings → General → jos, „Change visibility” → Private.
Dacă îl faci privat, pe server vei avea nevoie de un token (pasul 3).

## 1. Prima urcare pe GitHub (de pe laptop)

Ai nevoie de Git (git-scm.com). În VS Code, terminal deschis în folderul proiectului (cel cu `artisan`):

```powershell
cd C:\n\laragon\www\aprovizionare\sitesupply
powershell -ExecutionPolicy Bypass -File deploy\publica-github.ps1 -Mesaj "SiteSupply etapa 6"
```

Scriptul compilează interfața, verifică să nu urce `.env` / `vendor` / baza de date locală și face push.
La primul push se deschide fereastra de autentificare GitHub în browser.

**La fiecare etapă nouă:** instalezi zip-ul ca până acum (`install.ps1`), testezi local, apoi rulezi din nou `publica-github.ps1`.

## 2. Pregătire în cPanel Hostico (o singură dată)

1. **Select PHP Version** (sau MultiPHP Manager) → **PHP 8.3**, cu extensiile: `pdo_mysql`, `mbstring`, `intl`, `zip`, `gd`, `fileinfo`, `bcmath`, `openssl`, `curl`, `xml`
2. **MySQL Databases** → creezi baza `..._sitesupply`, un utilizator cu parolă și îi dai **ALL PRIVILEGES** pe bază
3. **Email Accounts** → un cont pentru trimiterea atenționărilor (ex. `aprovizionare@domeniul-tau.ro`)
4. **SSH Access** sau **Terminal** în cPanel. Dacă nu le găsești, cere-le de la suportul Hostico („acces SSH pentru Laravel”)
5. **SSL/TLS Status** → certificat gratuit pentru domeniu (aplicația se instalează pe telefon doar cu https)

## 3. Prima instalare pe server

În Terminal (cPanel) sau prin SSH:

```bash
cd ~
git clone https://github.com/nnoldi-hub/santiersmart.git santiersmart
# repository privat:  git clone https://<TOKEN>@github.com/nnoldi-hub/santiersmart.git santiersmart
#   (token: GitHub → Settings → Developer settings → Fine-grained tokens → acces doar la santiersmart, „Contents: Read-only”)
cd santiersmart
cp .env.hostico.example .env
nano .env            # completezi domeniul, baza de date și emailul; Ctrl+O, Enter, Ctrl+X
bash deploy/server-deploy.sh --first
php artisan sitesupply:create-tenant      # firma ta + contul de administrator
```

Dacă `php` e altă versiune decât 8.3, scriptul îți spune. Atunci rulezi cu calea completă, de ex.
`PHP=/opt/cpanel/ea-php83/root/usr/bin/php bash deploy/server-deploy.sh --first`.

Nu rula `db:seed` pe server: datele demo sunt doar pentru laptop.

## 4. Legarea domeniului de folderul `public`

Aplicația trebuie servită din `~/santiersmart/public`, nu din rădăcina proiectului.

**Varianta A – subdomeniu (cea mai simplă)**, de ex. `santier.domeniul-tau.ro`:
cPanel → **Domains** (sau Subdomains) → Create → Document Root: `santiersmart/public`.

**Varianta B – domeniul principal** (`public_html`):
```bash
cd ~
mv public_html public_html_vechi
ln -s ~/santiersmart/public public_html
```
(dacă ai deja un site în `public_html`, folosește varianta A)

Deschizi `https://domeniul-tau` → pagina de autentificare → intri cu contul creat la pasul 3.

## 5. Atenționările zilnice (Cron)

cPanel → **Cron Jobs** → Add New Cron Job → Minute `0`, Hour `7`, restul `*` → Command:

```
cd /home/rlwrgzez/santiersmart && php artisan sitesupply:alerts >> /dev/null 2>&1
```

**Raportul lunar pe email** (prima zi a lunii, la 8:00) – încă un cron: Minute `0`, Hour `8`, Day `1`, restul `*`:

```
cd /home/rlwrgzez/santiersmart && php artisan sitesupply:raport-lunar >> /dev/null 2>&1
```

**Inbox automat** (la 10 minute) – Minute `*/10`, restul `*`:

```
cd /home/rlwrgzez/santiersmart && php artisan sitesupply:inbox >> /dev/null 2>&1
```

**Backup zilnic al bazei de date** (la 2 noaptea; copiile se păstrează 30 de zile) – Minute `0`, Hour `2`, restul `*`:

```
cd /home/rlwrgzez/santiersmart && php artisan sitesupply:backup >> /dev/null 2>&1
```

Pe Hostico comenzile se rulează direct (nu prin `schedule:run`): funcțiile PHP de pornire a proceselor sunt dezactivate.
Serverul e pe ora României (`date` → EET). Test imediat: `php artisan sitesupply:alerts`.

## 5b. Inbox automat (documente pe email)

1. Contul de email (ex. `aprovizionare@santiersmart.ro`) există deja pentru trimitere (MAIL_*). Același cont e citit prin IMAP.
2. În `.env` pe server:
   ```
   SITESUPPLY_INBOX=true
   SITESUPPLY_INBOX_ADDRESS=aprovizionare@santiersmart.ro
   ```
   (dacă vrei alt cont pentru primire: `SITESUPPLY_INBOX_HOST`, `SITESUPPLY_INBOX_USERNAME`, `SITESUPPLY_INBOX_PASSWORD`)
3. `php artisan optimize`, apoi test: `php artisan sitesupply:inbox` → „Emailuri noi: … · fișiere: …”.
4. Adaugă cronul de la 10 minute (secțiunea 5).

Emailurile cu comenzi trimise din aplicație au „Reply-To” această adresă, deci răspunsurile furnizorilor ajung în inbox.
Emailurile citite se marchează „citit” în căsuță (rămân acolo, nu se șterg).

## 5c. Notificări push pe telefon

O singură dată, pe server:
```bash
cd ~/santiersmart && php artisan sitesupply:push-chei
```
Copiază cele două rânduri `VAPID_PUBLIC_KEY=…` și `VAPID_PRIVATE_KEY=…` în `.env`, apoi `php artisan optimize`.
Fiecare utilizator activează notificările din Profil → „Notificări pe acest telefon”.
Nu schimba cheile după aceea (toți ar trebui să reactiveze).

## 5d. Backup și restaurare

- Copiile sunt în `~/santiersmart/storage/app/backups/` (`baza-AAAA-LL-ZZ_HHMMSS.sql.gz`), nu sunt accesibile din web.
- Lista: `php artisan sitesupply:backup --lista` · backup imediat: `php artisan sitesupply:backup`
- Descarcă din când în când o copie pe calculator (cPanel → File Manager → click dreapta → Download).
- **Restaurare** (înlocuiește TOATE datele cu cele din copie):
  ```bash
  cd ~/santiersmart && php artisan down
  gunzip < storage/app/backups/baza-2026-12-20_020000.sql.gz | mysql -u UTILIZATOR_DB -p NUME_BAZA
  php artisan up
  ```
  (sau cPanel → phpMyAdmin → baza → Import → fișierul `.sql.gz`)

## 5e. Versiuni (de la v1.0.0)

- Versiunea e în fișierul `VERSION` și apare în aplicație (jos în meniu și în Profil).
- `deploy\publica-github.ps1` marchează automat fiecare versiune nouă pe GitHub (tag `v1.0.0`, `v1.1.0` …).
- Pe server:
  ```bash
  cd ~/santiersmart && bash deploy/server-deploy.sh            # ultima versiune
  cd ~/santiersmart && bash deploy/server-deploy.sh v1.0.0     # o versiune anume / înapoi la una mai veche
  ```
  Înainte de fiecare actualizare se face automat un backup al bazei de date.
- Revenirea la o versiune mai veche e sigură pentru că versiunile noi doar ADAUGĂ în baza de date
  (tabele și coloane opționale) – regulă verificată de teste (`V1BaselineTest`).

## 5f. Testare pe copia datelor (înainte de fiecare versiune nouă)

1. Pe server: `cd ~/santiersmart && php artisan sitesupply:copie-anonima` → fișierul
   `storage/app/backups/copie-anonima-….sql.gz` (numele, emailurile, telefoanele, adresele, CUI-urile și notele sunt înlocuite;
   cantitățile, prețurile și datele rămân). Descarcă-l din cPanel → File Manager.
2. Pe laptop, în HeidiSQL (Laragon): creează baza `sitesupply_copie`.
3. În proiect: copiază `.env` ca `.env.copie` și schimbă `DB_CONNECTION=mysql`, `DB_DATABASE=sitesupply_copie`,
   `DB_USERNAME=root`, `DB_PASSWORD=` (cum e la Laragon), `APP_ENV=local`.
4. Încarcă copia cu versiunea pe care o are serverul acum, salvează amprenta, apoi actualizează:
   ```powershell
   php artisan sitesupply:importa-copie C:\cale\copie-anonima-....sql.gz --env=copie
   php artisan sitesupply:verifica-date --salveaza=inainte.json --env=copie
   php artisan migrate --env=copie
   php artisan sitesupply:verifica-date --compara=inainte.json --env=copie
   ```
   Ultima comandă trebuie să spună „Identic”. Comanda de import refuză orice bază al cărei nume nu conține „copie”.
5. Opțional: `php artisan serve --env=copie` și te uiți prin aplicație (parola oricărui utilizator din copie: `copie1234`,
   emailurile devin `user<ID>@exemplu.test`).
6. Șterge copia de pe server după ce ai descărcat-o (conține în continuare cantități și prețuri reale).

## 6. Actualizări (după fiecare etapă)

Laptop:
```powershell
powershell -ExecutionPolicy Bypass -File deploy\publica-github.ps1 -Mesaj "Etapa 7"
```
Server (Terminal / SSH):
```bash
cd ~/santiersmart && bash deploy/server-deploy.sh
```
Scriptul pune aplicația în mentenanță câteva secunde, aduce codul, instalează pachetele, rulează migrările noi
și pornește din nou. Datele din baza de date rămân.

## Ștergerea datelor de test

```bash
cd ~/santiersmart
php artisan sitesupply:goleste          # comenzi, recepții, ciorne, facturi, necesar, mementouri, atenționări, jurnal
php artisan sitesupply:goleste --tot    # + șantiere, furnizori, materiale (pornești de la zero)
```
Arată ce se va șterge și cere să scrii `STERG`. Firma și utilizatorii rămân. Nu se poate anula.

## Probleme frecvente

| Simptom | Rezolvare |
| --- | --- |
| Eroare 500 la deschidere | `tail -50 storage/logs/laravel-*.log` și trimite-mi textul |
| Pagină fără stil (doar text) | lipsește `public/build`: rulează `publica-github.ps1` pe laptop și apoi deploy pe server |
| „could not find driver” | extensia `pdo_mysql` nu e bifată la PHP 8.3 |
| Upload poze avize eșuează | Select PHP Version → Options: `upload_max_filesize = 20M`, `post_max_size = 25M` |
| Nu vin emailuri | verifică `MAIL_*` din `.env`; test: `php artisan sitesupply:alerts` |
| Ai schimbat `.env` și nu se vede | `php artisan optimize` |
| Eroare 500 fără nimic în `storage/logs` | o directivă din `public/.htaccess` nepermisă de Hostico (ex. `Options`) |
| Composer: `Call to undefined function escapeshellarg()` | `php -d disable_functions= ~/bin/composer install --no-dev -o` (scriptul o face singur) |
