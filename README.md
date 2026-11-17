# Utilități – monitorizare facturi

Aplicație PHP + MySQL pentru evidența facturilor de utilități, cu reminder zilnic pe Telegram.

**Ce face (MVP):**
- Ții lista de furnizori, iar pentru fiecare setezi **ziua din lună în care se emite factura** și, opțional, după câte zile e scadența.
- Introduci facturile: sumă, nr., emitere, scadență, index contor și **PDF-ul atașat** (stocat privat, în afara `public_html`).
- **În fiecare dimineață primești un mesaj pe Telegram** cu:
  - 📥 facturile care ar fi trebuit emise și încă nu sunt introduse (pentru luna curentă și cea trecută)
  - 💳 facturile neplătite cu scadența în următoarele 3 zile sau deja depășită
- „Fără factură” pentru o lună oprește reminderul pentru acel furnizor în luna respectivă.
- Dashboard pe lună, listă de facturi cu filtre și marcare „plătită” dintr-un click.

Cerințe: PHP ≥ 8.1 (cu `pdo_mysql`, `curl`, `fileinfo`, `mbstring`, `iconv`; `imap` pentru importul din email) și MySQL/MariaDB. Nu are dependențe Composer.

---

## Structură

```
public/        ← DOCUMENT ROOT (singurul folder accesibil din web)
src/           ← logica aplicației
cron/daily.php ← reminderul zilnic (rulat de cron)
cron/mail_import.php ← importul facturilor din email (cron la 15 min)
bin/           ← scripturi CLI: migrate.php, create_user.php
migrations/    ← schema SQL
storage/pdfs/  ← PDF-urile (nu sunt în git)
storage/emails/ ← emailurile originale importate (nu sunt în git)
tests/         ← php tests/run.php
config.php     ← configurarea ta (NU e în git); pornești de la config.example.php
```

## Instalare pe cPanel

### 1. Codul
Cea mai simplă variantă e **cPanel → Git™ Version Control → Create**:
- *Clone URL*: `git@github.com:raduiionescu/Utilitati.git`. Pentru un repo privat, adaugă mai întâi cheia SSH a contului cPanel ca **Deploy key** în GitHub (Settings → Deploy keys). Cheia o generezi din cPanel → SSH Access.
- *Repository Path*: `/home/USER/utilitati`, adică **în afara** `public_html`.

Pentru actualizări ulterioare: **Manage → Pull or Deploy → Update from Remote**.

> Variantă fără Git: urci fișierele prin File Manager sau FTP în `/home/USER/utilitati`.

### 2. Domeniul
**Variantă A — într-un subfolder al unui domeniu existent** (ex. `adera.webcargo.ro/utilitati`): clonează proiectul direct în `<document root al domeniului>/utilitati`. `.htaccess`-ul din rădăcina proiectului trimite toate cererile în `public/`, deci `src/`, `config.php` etc. nu sunt accesibile din web. În acest caz pune `storage_path` și `email_storage_path` **în afara** folderului web (ex. `/home/USER/utilitati-data/pdfs`).

**Variantă B — subdomeniu dedicat:**
**cPanel → Domains** (sau *Subdomains*): creează de ex. `facturi.domeniul-tau.ro` cu **Document Root** = `/home/USER/utilitati/public`.
Activează SSL din **SSL/TLS Status → Run AutoSSL**, apoi decomentează redirecționarea HTTPS din `public/.htaccess`.

### 3. Baza de date
**cPanel → MySQL® Databases**: creează o bază de date și un utilizator, apoi adaugă utilizatorul la bază cu **ALL PRIVILEGES**.

### 4. Configurare
În File Manager, copiază `config.example.php` în `config.php` și completează:
- `app_url`: ex. `https://facturi.domeniul-tau.ro`
- `db.*`: datele de la pasul 3
- `install_key`: un șir lung aleatoriu (temporar)

### 5. Instalare
Deschide `https://facturi.domeniul-tau.ro/install.php?key=CHEIA_TA`. Pagina creează tabelele și primul utilizator.
**După aceea golește `install_key` în `config.php`** (`'install_key' => ''`).

> Dacă ai SSH: `php bin/migrate.php` și `php bin/create_user.php radu` fac același lucru.

### 6. Telegram
1. În Telegram, scrie lui **@BotFather** → `/newbot` → alege un nume → primești un **token**.
2. Pune tokenul în `config.php` la `telegram.bot_token`.
3. Deschide botul tău în Telegram și apasă **Start**.
4. În aplicație, mergi la **Setări → Caută conversații** → alege conversația ta (astfel se salvează `chat_id`).
5. Apasă **Trimite mesaj de test**.

### 7. Cron
**cPanel → Cron Jobs → Add New Cron Job**, la ora dorită (ex. 08:00):
```
0 8 * * * /usr/local/bin/php /home/USER/utilitati/cron/daily.php >/dev/null 2>&1
```
Cron-ul folosește fusul orar al serverului. Dacă serverul e pe UTC, 08:00 în România înseamnă `0 6` iarna și `0 5` vara. Mai simplu: alege ora după ce verifici în Setări când a sosit primul mesaj.

Opțiuni utile la testare (din Terminal/SSH):
```
php cron/daily.php --dry-run                 # afișează mesajul, nu-l trimite
php cron/daily.php --dry-run --date=2026-12-07
php cron/daily.php --force                   # retrimite chiar dacă azi s-a trimis
```

## Import din email (Gmail → cPanel → aplicație)

Facturile primite pe Gmail ajung automat în aplicație, cu PDF-ul atașat și datele extrase din textul emailului (număr, sumă, total de plată, cod client).

```
Gmail (filtru) ──forward──► facturi@domeniul-tau.ro ──IMAP, la 15 min──► aplicație ──► Telegram 📥
```

### Configurare
1. **cPanel → Email Accounts → Create**: `facturi@domeniul-tau.ro`, cu o parolă puternică.
2. În `config.php`, completează secțiunea `mail`:
   ```php
   'mail' => [
       'enabled'  => true,
       'host'     => 'localhost',
       'port'     => 993,
       'flags'    => '/imap/ssl/novalidate-cert',
       'user'     => 'facturi@domeniul-tau.ro',
       'password' => '...',
       'processed_folder' => 'Procesate',
       'allowed_forwarders' => ['adresa-ta@gmail.com'],
   ],
   ```
   Ai nevoie de extensia PHP `imap` (cPanel → Select PHP Version → Extensions).
3. **Gmail → Setări → Redirecționare și POP/IMAP → Adaugă o adresă de redirecționare** → `facturi@domeniul-tau.ro`.
   Codul de confirmare îl primești pe acea adresă; îl citești din **cPanel → Email Accounts → Check Email** (Webmail).
   Nu activa redirecționarea pentru *toate* emailurile: filtrul de la pasul următor se ocupă de asta.
4. **Gmail → Creează filtru**, de exemplu pentru Hidroelectrica:
   - De la: `crm@hidroelectrica.ro` · Subiect: `factura` · Are atașament
   - Acțiuni: **Redirecționează către** `facturi@domeniul-tau.ro` și **Aplică eticheta** „Facturi”, ca să păstrezi și o copie în Gmail.
5. În aplicație: **Furnizori → Adaugă furnizor → șablon „Hidroelectrica”**. Completează ziua emiterii, zilele până la scadență și **codul de client**.
6. **Cron** la 15 minute:
   ```
   */15 * * * * /usr/local/bin/php /home/USER/utilitati/cron/mail_import.php >/dev/null 2>&1
   ```
7. **Test**: în Gmail deschide o factură mai veche → ⋮ → *Descarcă mesajul* (.eml) → în aplicație **Emailuri → Importă**.
   Altă variantă: dă forward manual la acel email către `facturi@...` și apasă **Verifică acum căsuța**.

### Ce se întâmplă cu fiecare email
| Situație | Rezultat |
|---|---|
| Factură recunoscută | Se creează factura cu PDF, iar pe Telegram primești 📥 cu suma. Dacă *Total de plată* > *Valoare factură curentă*, primești și avertisment de sold anterior. |
| Lipsește suma, lipsește PDF-ul sau codul de client diferă | Factura se creează marcată **„de verificat”**: apare pe pagina principală și în reminderul zilnic până o salvezi din formular. |
| Aceeași factură a doua oară (Message-ID, număr factură sau PDF identic) | **Duplicat**: nu se creează altă factură, primești doar ℹ️ pe Telegram. |
| Expeditor necunoscut | **Nerecunoscut**: primești ❓ pe Telegram, iar în **Emailuri** alegi furnizorul (cu opțiunea „reține expeditorul” pentru data viitoare). |
| Eroare la procesare | **Eroare**: primești ⚠️ pe Telegram și un buton **Reîncearcă** în **Emailuri**. Emailul original e păstrat în `storage/emails`. |
| Newsletter fără PDF și fără date de factură | **Ignorat** |
| Email care nu vine de la adresele din `allowed_forwarders` | **Ignorat** (protecție anti-spam) |
| Căsuța nu poate fi citită (parolă greșită, server căzut) | Emailurile rămân în INBOX și se reîncearcă la rularea următoare. După 3 eșecuri la rând primești ⚠️ pe Telegram. |

Emailurile procesate sunt mutate în folderul **Procesate** al căsuței; nu se șterge nimic.
Chiar dacă forward-ul nu ajunge deloc, reminderul de dimineață te anunță că factura lipsește.

Etichetele folosite pentru extragerea datelor (ex. „Valoare factură curentă”) se pot modifica la fiecare furnizor, în secțiunea *Import din email*, pentru furnizori cu alt format de email.

## Teste
```
php tests/run.php
```
Testează parserul de email și extragerea datelor, cu emailuri de probă construite după modelul Hidroelectrica (`tests/fixtures.php`).

## Locuri de consum
Fiecare furnizor poate avea un **loc de consum** (ex. „Acasă”, „Adela Studio”). Pentru același furnizor la două adrese adaugi doi furnizori, fiecare cu **codul de client** al locului respectiv. Importul din email îi deosebește după acest cod. Pe pagina principală, furnizorii sunt grupați pe locuri.

## Rapoarte
Pagina **Rapoarte** arată, pentru anul ales, totalurile pe **luni × locuri de consum**, pe furnizori și pe categorii, cu filtru pe loc de consum și export CSV pentru Excel. Pe pagina principală, totalul lunii e defalcat pe locuri de consum.

## Actualizare
Copiezi fișierele noi peste cele existente (Git „Deploy HEAD Commit” sau o arhivă fără `config.php`). Modificările bazei de date se aplică **automat** la prima accesare, fără `install.php`.

## Cum se calculează reminderele
- Fiecare factură aparține unei **luni** (luna emiterii, `AAAA-LL`).
- Din ziua de emitere setată la furnizor (dacă luna are mai puține zile, se ia ultima zi) și până introduci o factură pentru luna respectivă, primești reminder în fiecare dimineață.
- Se verifică și **luna trecută**, ca să nu scape o factură uitată la trecerea în luna nouă. Excepție: luna dinaintea zilei în care ai adăugat furnizorul.
- Furnizorii **inactivi** nu generează remindere.
- Se trimite cel mult un mesaj pe zi. Dacă nu e nimic de amintit, nu se trimite nimic.

## Securitate
- Parole cu `password_hash`, blocare după 5 încercări greșite în 15 minute, token CSRF pe toate formularele.
- PDF-urile stau în `storage/pdfs` (în afara document root) și sunt servite doar după autentificare. Se acceptă doar PDF-uri reale (verificare MIME + semnătură), iar duplicatele sunt detectate după hash.
- `config.php` și PDF-urile nu intră niciodată în git.
- **Backup**: include în backupul cPanel atât baza de date, cât și folderul `storage/pdfs`.

## Etapele următoare
- [ ] Butoane inline în Telegram (✅ Plătită, 🚫 Fără factură) și **trimiterea PDF-ului direct botului**
- [x] Import automat din email (Gmail filtru → forward → cPanel)
- [ ] Deploy automat cu GitHub Actions
- [ ] Grafice și rapoarte lunare, detectarea facturilor anormal de mari
