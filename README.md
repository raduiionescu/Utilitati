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

Cerințe: PHP ≥ 8.1 (cu `pdo_mysql`, `curl`, `fileinfo`) și MySQL/MariaDB. Nu are dependențe Composer.

---

## Structură

```
public/        ← DOCUMENT ROOT (singurul folder accesibil din web)
src/           ← logica aplicației
cron/daily.php ← reminderul zilnic (rulat de cron)
bin/           ← scripturi CLI: migrate.php, create_user.php
migrations/    ← schema SQL
storage/pdfs/  ← PDF-urile (nu sunt în git)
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
- [ ] Import automat din email (Gmail filtru → forward → cPanel), cu tabelul `email_rules` deja pregătit
- [ ] Deploy automat cu GitHub Actions
- [ ] Grafice și rapoarte lunare, detectarea facturilor anormal de mari
