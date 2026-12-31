# Hotel Property Management System (PMS)

## Overview

HotelManagementSystem ist ein Symfony-basiertes Property-Management-System (PMS)
für Hotels und Ferienwohnungen mit iCal-Anbindung an Booking.com,
FeWo-direkt/HomeAway und Google Kalender.

## Features

- ✅ Direct booking API for your website
- ✅ Real-time availability checks against external calendars
- ✅ Automatic import of Booking.com/HomeAway/Google Calendar reservations
- ✅ Multi-layer overbooking prevention
- ✅ Optimistic locking for concurrent bookings
- ✅ CMS functionality (reusing Blog system for pages)
- ✅ Rate-Limiting der Buchungs-API (IP-basiert, 5 Buchungen / 10 Minuten)
- ✅ iCal-Export-Feed pro Wohnung (Sperrzeiten an Portale, Token rotierbar)
- ✅ Booking.com-Sperr-Assistent im Admin-Bereich (Extranet-Link je Wohnung)
- ✅ Anzahlung/Teilzahlung: Anzahlungsrechnung, Zahlungsfristen, Erinnerung und automatische Storno per Mail-Vorlagen aus dem Admin-Bereich
- ✅ Buchungsbestätigungs-E-Mail an Gäste (Vorlage `email_booking_confirmation`, im Admin pflegbar)
- ✅ Hilfe- und Tutorial-Seite im Admin-Bereich (inkl. geführter Touren mit TTS-Audio)
- ✅ DSGVO-Datenminimierung in Logs (Gast-E-Mails pseudonymisiert) und cron-freie Token-Bereinigung (`app:purge-tokens` läuft automatisch einmal täglich, Command optional)
- ✅ Modular frontend (Symfony Stimulus + Asset Mapper, keine Node-Abhängigkeit)
- ✅ Login, Registrierung und Logout (`/login`, `/register`)
- ✅ Einladungslink-basierte Registrierung: Der erste registrierte Account wird Bootstrap-Admin, alle weiteren nur per einmaligem Einladungslink (7 Tage gültig, über das Admin-Dashboard versendet)
- ✅ Passwort-Login ausschließlich für Admins; Gäste erhalten nach E-Mail-Eingabe einen 15 Minuten gültigen Magic-Link zum Gäste-Bereich (`/guest/reservation`) – nur wenn eine anstehende oder laufende Reise vorliegt
- ✅ Gäste-Bereich mit Reservierungsübersicht, Dokumenten, Status und Stornierung inkl. konfigurierbarer Storno-Staffel (`CANCELLATION_POLICY`-Setting)
- ✅ Aufbettungen: Anzahl je Wohnung einstellbar, Preis pro Person/Nacht mit saisonabhängigem Override
- ✅ Globaler Service-Katalog (z.B. Frühstück, Haustier): vier Preislogiken (pro Person/Nacht, pro Person, pro Unterkunft/Nacht, pro Unterkunft), individueller Servicetext, Pflicht oder optional, Zuweisung pro Wohnung und saisonabhängige Preis-Overrides
- ✅ Buchungsflow mit Extras: Aufbettungen und optionale Services wählbar, Preise werden zum Buchungszeitpunkt eingefroren
- ✅ Admin-Bereich für Buchungen und Zimmer (`/admin`, nur `ROLE_ADMIN`)

## Frontend-Struktur

- `templates/website/` – Twig-Templates der Website (Layout in `base.html.twig`, Sektionen als Partials)
- `templates/auth/` – Login- und Registrierungsseite
- `templates/admin/` – Admin-Dashboard (Buchungen & Zimmer)
- `assets/controllers/` – Stimulus-Controller (`nav`, `carousel`, `rooms`, `booking`, `auth-form`, `logout`, `session-nav`, `admin-dashboard`)
- `assets/lib/` – geteilte Helfer (API-Calls, Formatierung)
- `importmap.php` – JS-Abhängigkeiten (verwalten mit `php bin/console importmap:require <paket>`)
- Tailwind CSS wird lokal kompiliert (kein CDN): nach Template- oder Klassenänderungen `npm ci && npm run build:css` ausführen.

Admin-Zugang (Fixtures): `admin@example.com` / `password123` (in Produktion ändern!).

## Requirements

### Option A: Docker (Recommended for Development)

- Docker 24+
- Docker Compose 2.20+

### Option B: Local Installation

- PHP 8.2+ (extensions: pdo_mysql/pdo_pgsql, gd, mbstring, xml, curl, ctype, iconv)
- Symfony 7.3+
- PostgreSQL 13+ or MySQL 8+
- Composer
- Composer
- Cron access optional: Kalender-Sync, Zahlungs- und Token-Verarbeitung laufen automatisch nach HTTP-Requests

## Installation

### Docker (Recommended)

```bash
# 1. Clone the repository
git clone https://github.com/Jens-Smit/HotelManagementSystem.git
cd HotelManagementSystem

# 2. Copy environment file (optional, defaults work out of the box)
cp .env.docker .env

# 3. Start everything with one command
docker compose up -d
# Or use: make up
```

That's it! The entrypoint automatically:
- Installs composer dependencies
- Waits for the database
- Generates JWT keys
- Runs migrations
- Clears cache
- Installs assets

**Access the services:**

| Service | URL |
|---------|-----|
| Application / API documentation | http://localhost:8080 (redirects to `/api/doc`) |
| Mailpit (Email testing) | http://localhost:8025 |
| Adminer (Database UI) | http://localhost:8081 |
| MySQL/MariaDB | localhost:3306 |

**Useful Make commands:**

```bash
make help          # Show all available commands
make up            # Start containers
make down          # Stop containers
make logs          # Show logs
make shell         # Open shell in PHP container
make console CMD="cache:clear"  # Run Symfony console
make test          # Run tests
make db-migrate    # Run migrations
make db-fixtures   # Load demo data
```

### Local Installation (without Docker)

```bash
# 1. Clone and install dependencies
composer install

# 2. Configure database
cp .env .env.local
# Edit DATABASE_URL in .env.local

# 3. Run migrations
php bin/console doctrine:migrations:migrate

# 4. Generate JWT keypair
php bin/console lexik:jwt:generate-keypair

# 5. (Optional) Load demo data (user, rooms, posts)
php bin/console doctrine:fixtures:load

# 6. (Optional) Cron-Jobs – nicht erforderlich:
# Kalender-Abgleich, Anzahlungs-Verarbeitung und Token-Bereinigung laufen
# automatisch nach HTTP-Requests (kernel.terminate), gedrosselt:
#   - Kalender-Sync: ein Zimmer pro Lauf, max. alle 15 Minuten (LockFactory-Sperre)
#   - Zahlungen: max. ein Lauf pro Stunde
#   - Token-Bereinigung: max. ein Lauf pro Tag
# Bei wenig Traffic können die Commands zusätzlich als Cron laufen:
# */15 * * * * cd /path/to/project && php bin/console app:sync-calendars >> /var/log/pms-sync.log 2>&1
# 0 6 * * * cd /path/to/project && php bin/console app:process-payments >> /var/log/pms-payments.log 2>&1
# 30 3 * * * cd /path/to/project && php bin/console app:purge-tokens >> /var/log/pms-purge.log 2>&1
```

## Configuration

### Environment Variables

```env
# Database
DATABASE_URL="postgresql://user:password@127.0.0.1:5432/pms_db"

# iCal Settings (defaults; can be overridden at runtime in the admin area, DB value wins over Env)
ICAL_FETCH_TIMEOUT=5  # seconds
ICAL_CACHE_TTL=300  # Cache-Dauer (Sekunden) für externe Feeds bei Echtzeitprüfungen, 0 = kein Caching
BOOKING_FAIL_STRATEGY=closed  # "closed" rejects bookings when an iCal check fails (production default), "open" lets them pass (logged)

# Cookies
SECURE_COOKIES=true  # Secure-Flag für Auth-Cookies (Pflicht in Produktion mit HTTPS)

# Email (Buchungsbestätigung, Anzahlung, Magic-Link, Kontakt)
MAILER_DSN=smtp://user:pass@smtp.example.com:587
CONTACT_FROM_EMAIL=noreply@example.de
CONTACT_FROM_NAME="Altstadtferienwohnung"  # optionaler Anzeigename des Absenders
```

### Kalenderanbindung (iCal) mit Booking.com, FeWo-direkt/HomeAway und Google Kalender

Die Anbindung funktioniert in **beide Richtungen**:

1. **Import (Kanal → PMS):** Pro Wohnung werden die iCal-URLs der Portale hinterlegt. Das System lädt die Belegungen
   automatisch nach HTTP-Requests (max. alle 15 Minuten, ein Zimmer pro Lauf) und prüft sie zusätzlich **in Echtzeit vor jeder Buchung**.
   Umbuchungen und Stornos im Portal werden dabei automatisch nachgezogen bzw. freigegeben.
2. **Export (PMS → Kanal):** Jede Wohnung stellt einen eigenen, token-geschützten iCal-Belegungs-Feed bereit.
   Diese URL wird **bei Booking.com & Co. hinterlegt**, damit die Portale die eigene Belegung sehen und keine
   Doppelbuchungen mehr annehmen.

Alle URLs werden pro Wohnung im Admin-Bereich (`/admin` → **Ferienwohnungen** → **Kanäle & Kalender-Export**)
verwaltet. Zugelassen sind ausschließlich `https`-URLs zu öffentlichen Hosts (SSRF-Schutz).

#### 1. Export-Feed bei Booking.com & Co. hinterlegen

Der Feed hat die Form `https://<deine-domain>/ical/<slug>/<token>.ics` und wird pro Wohnung im Admin-Bereich
unter „Kanäle & Kalender-Export“ angezeigt (Kopierr-Button). Die URL enthält ein nicht erratbares Token –
jeder mit der URL kann die Belegung lesen, daher wie ein Passwort behandeln. Über denselben Dialog kann das
Token jederzeit neu generiert werden (alle bisher hinterlegten URLs werden damit ungültig und müssen in den
Portalen neu hinterlegt werden).

- **Booking.com:** Extranet → Wohnung öffnen → *Kalender* → *Kalender synchronisieren* →
  „Kalender importieren (iCal-URL)“ bzw. „Kalender-Feed“ → Export-Feed-URL einfügen und speichern.
- **FeWo-direkt / HomeAway:** Objekt öffnen → *Kalender* → *Kalender synchronisieren / iCal importieren* →
  Export-Feed-URL als „Import-URL“ hinterlegen.
- **Google Kalender:** „Weitere Kalender“ → *über URL* → Export-Feed-URL einfügen. Die Belegung erscheint
  danach als zusätzlicher Kalender.

#### 2. iCal-URLs der Portale im PMS hinterlegen (Import)

**Booking.com:**
1. Im Booking.com-Extranet anmelden
2. Wohnung → *Kalender* → *Kalender synchronisieren*
3. Unter „Kalender exportieren (iCal-URL)“ die URL kopieren
4. Im Admin-Bereich bei der Wohnung unter „Kanäle“ in das Feld **Booking.com** einfügen und „Jetzt synchronisieren“ klicken

**HomeAway / FeWo-direkt:**
1. Im HomeAway-/FeWo-direkt-Dashboard anmelden
2. Objekt → *Kalender* → *Kalender exportieren*
3. iCal-Link kopieren
4. Im Admin-Bereich im Feld **FeWo-direkt / HomeAway** hinterlegen und synchronisieren

**Google Kalender:**
1. Google Kalender öffnen → Kalender-Einstellungen („Einstellungen und Freigabe“)
2. Unter „Adresse im iCal-Format“ die private iCal-URL kopieren
   (beginnt mit `https://calendar.google.com/calendar/ical/...`)
3. Im Admin-Bereich im Feld **Google Kalender** hinterlegen und „Jetzt synchronisieren“ klicken

#### 3. Automatischer Abgleich

Der Abgleich läuft ohne Cron-Job automatisch nach HTTP-Requests (auch beim Abruf
des iCal-Exports): pro Lauf wird das am längsten nicht abgeglichene Zimmer
synchronisiert, höchstens alle 15 Minuten. Bei wenig Traffic optional per Cron:

```bash
*/15 * * * * cd /path/to/project && php bin/console app:sync-calendars >> /var/log/pms-sync.log 2>&1
```

Pro Kanal und Wohnung zeigt der Admin-Bereich den **letzten Sync-Zeitpunkt** und etwaige **Fehlermeldungen**.
Schlägt ein iCal-Abruf fehl, steuert `BOOKING_FAIL_STRATEGY` das Verhalten (siehe oben).

## Benötigte GitHub Secrets

Die CI (`.github/workflows/tests.yml`) läuft **ohne Secrets vollständig** (Tests, Lint, Build). Secrets sind nur
für den automatischen **SFTP-Deploy** nach `main` erforderlich – fehlt `SFTP_HOST`, wird der Deploy sauber
übersprungen.

Unter *Settings → Secrets and variables → Actions → Repository secrets* hinterlegen:

| Secret | erforderlich | Beschreibung |
|--------|--------------|--------------|
| `SFTP_HOST` | Ja (Deploy) | Hostname des Webservers, z.B. `sftp.example.com`. Steuert, ob der Deploy überhaupt ausgeführt wird. |
| `SFTP_USER` | Ja (Deploy) | SFTP-Benutzername auf dem Webserver. |
| `SFTP_PASSWORD` | Ja (Deploy) | Passwort des SFTP-Benutzers. |
| `SFTP_PORT` | Optional | SFTP-Port, Standard `22` wenn nicht gesetzt. |
| `SFTP_TARGET` | Ja (Deploy) | Absoluter Zielpfad auf dem Server, in den gespiegelt wird, z.B. `/var/www/hms`. |

Hinweise:
- Der Deploy spiegelt das Projekt per `lftp` auf den Server und **löscht** entfernte Dateien, die lokal nicht
  mehr existieren (`mirror --reverse --delete`). Ausgeschlossen sind u.a. `.env*`, `config/jwt/`,
  `public/uploads/` und das komplette `var/` (Caches, Logs, Sessions) – Produktionsgeheimnisse, Uploads und
  der Server-Cache bleiben also unangetastet. Nach dem Spiegeln entfernt der Deploy zusätzlich einen
  eventuell noch vorhandenen, früher gespiegelten `var/cache` vom Server, da ein CI-Cache (absolute
  Runner-Pfade) das Asset-Mapping auf dem Server brechen würde.
- Weitere Produktionswerte wie `APP_SECRET`, `DATABASE_URL` oder `MAILER_DSN` gehören **nicht** in die GitHub
  Secrets, sondern in die `.env.local` auf dem Server (Environment-Bereich `production`).


## Admin Area (/admin)

The admin area is the operating console for the whole object portfolio (no code or DB access required):

- **Buchungskalender**: week and month view with one row per apartment, booking bars (guest, guest count, channel, status), navigation and legend
- **Manuelle Buchung / Blockierung**: manual or phone bookings with guest count (limited by capacity) and maintenance blocks
- **Ferienwohnungen (CRUD)**: create apartments (slug is generated automatically), edit all master data (description, amenities, features, size, floor), deactivate (bookings keep referencing them)
- **Galerie**: upload JPEG/PNG/WebP (max. 5 MB from MAX_FILE_SIZE), automatic thumbnails, order via ↑, delete incl. physical file; external image URLs keep working
- **Saisonzeiten**: per-apartment seasons with price per night and optional cleaning fee; one date may belong to only one season (overlaps are rejected), base price is the fallback; season end = last overnight stay
- **Kalenderkanäle**: iCal URLs for Booking.com, HomeAway/FeWo-direkt and Google Calendar per apartment, sync status (last run, error message) and "Jetzt synchronisieren"
- **Betriebseinstellungen**: `ICAL_FETCH_TIMEOUT`, `BOOKING_FAIL_STRATEGY`, `MAX_FILE_SIZE` editable at runtime (whitelist only; DB value overrides Env). E-mail settings and infrastructure secrets stay Env-only by design.

Admin API endpoints are documented via `/api/doc` (Nelmio/OpenAPI).

## API Documentation

### POST /api/bookings
Create a new booking (with real-time availability check).

**Request:**
```json
{
  "room_id": "uuid",
  "start_date": "2025-06-01",
  "end_date": "2025-06-05",
  "guest_name": "Max Mustermann",
  "guest_email": "max@example.com",
  "guest_phone": "+49123456789"
}
```

**Success Response (201):**
```json
{
  "success": true,
  "booking_id": "uuid",
  "booking_hash": "abc123...",
  "total_price": 400.00,
  "message": "Booking confirmed"
}
```

**Conflict Response (409):**
```json
{
  "success": false,
  "error": "EXTERNAL_CONFLICT",
  "message": "Room not available (Booking.com reservation exists)"
}
```

### GET /api/rooms/{id}/availability
Check room availability.

**Query Parameters:**
- `start_date` (required): Y-m-d format
- `end_date` (required): Y-m-d format
- `real_time` (optional): boolean, default true

**Response:**
```json
{
  "available": true,
  "room_id": "uuid",
  "start_date": "2025-06-01",
  "end_date": "2025-06-05",
  "price_per_night": 100.00,
  "total_price": 400.00,
  "checks_performed": ["internal_database", "booking_com_ical", "homeaway_ical"]
}
```

Full API documentation: [docs/api_dokumentation.md](docs/api_dokumentation.md) · [docs/openapi.yaml](docs/openapi.yaml)

## Architecture

See [docs/pms_architecture.md](docs/pms_architecture.md) for detailed architecture documentation.

### Key Components

- **Entities:** Room, Booking, AvailabilitySnapshot
- **Services:** ICalSyncService, BookingService, AvailabilityService
- **Commands:** app:sync-calendars
- **Controllers:** BookingController, AvailabilityController

### Overbooking Prevention (5 Layers)

1. Database constraints (unique indexes)
2. Optimistic locking (version fields)
3. Real-time iCal checks before booking
4. Periodic background sync (every 15 min)
5. Manual blocking capability

## Project Knowledge Base

A compact knowledge base covering architecture, overbooking prevention,
quality status and all fixes is available in **[docs/WISSENSDATENBANK.md](docs/WISSENSDATENBANK.md)**
(German).

## Testing

```bash
# Run all tests (420 Tests, alle grün)
php bin/phpunit

# Statische Analyse (Level 6, läuft auch in der CI)
vendor/bin/phpstan analyse

```

## Monitoring

### Check Sync Status

```bash
# View recent sync logs
tail -f /var/log/pms-sync.log

# Manual sync
php bin/console app:sync-calendars

# Check last sync timestamps in database
SELECT id, name, last_sync_booking, last_sync_homeaway
FROM rooms
WHERE is_active = true;
```

### Health Check

```bash
curl http://localhost:8000/health
```

## Troubleshooting

### Sync Failures

**Problem:** "iCal fetch timeout"
**Solution:** Check network connectivity to Booking.com/HomeAway. Verify iCal URLs are still valid.

**Problem:** "Parse error in iCal feed"
**Solution:** Download the iCal file manually and check for formatting issues. Contact platform support if malformed.

### Concurrent Bookings

**Problem:** "OptimisticLockException"
**Solution:** This is expected behavior - the user will be asked to retry. Verify the retry mechanism works.

## Support

Bei Fragen und Problemen:
- Fehler und Wünsche über die [GitHub Issues](https://github.com/Jens-Smit/HotelManagementSystem/issues) des Repositories melden
- E-Mail an den Betreiber (siehe Impressum der Produktiv-Instanz)
- Dokumentation: [docs/](docs/), insbesondere [docs/WISSENSDATENBANK.md](docs/WISSENSDATENBANK.md) und [docs/benutzerhandbuch.md](docs/benutzerhandbuch.md)

## License

Dieses Projekt ist unter der Apache License 2.0 lizenziert. Details siehe [LICENSE](LICENSE).

## Sprachausgabe der Hilfe-Touren (TTS-Audios)

Die Hilfe-Seite liest jeden Tour-Schritt optional vor. Wenn unter `public/audio/help-tour/` eine passende MP3-Datei existiert, wird sie abgespielt; andernfalls greift automatisch die Browser-Sprachsynthese (mit Auswahl der natürlichsten deutschen Stimme).

**Speicherort:** `public/audio/help-tour/`
**Dateiname:** SHA-1-Hash (hex, 40 Zeichen) des zu sprechenden Textes, Endung `.mp3`

Die Audios können mit einem beliebigen TTS-Dienst erzeugt werden (z. B. TTSMaker, TTSFree, ElevenLabs Free-Tier). Pro Zeile unten den Text beim Dienst eingeben, das Ergebnis als MP3 herunterladen und unter dem angegebenen Dateinamen ablegen. Es müssen nicht alle Dateien vorhanden sein – jeder fehlende Schritt nutzt die Browser-Stimme.

| Dateiname | Text |
|---|---|

**Abschnitt: 1. Buchungskalender**

| `8973db9c8ca5e9b816bf689955a3357dbbd135e4.mp3` | Mit dieser Auswahl wechselst du zwischen der Monats- und der Wochenansicht. Die Monatsansicht zeigt alle Buchungen des Monats auf einen Blick, die Wochenansicht eignet sich für die Feinsteuerung einzelner Tage. Gerade schaltet die Demo auf die Wochenansicht um. |
| `8b60b5cc43aee5e080e05b0c6ccaedda9cba3c84.mp3` | Jede Zeile steht für eine Wohnung, jeder farbige Balken für eine Buchung. Die Farbe zeigt den Buchungskanal: Grün bedeutet Website, Blau Booking.com, Terrakotta FeWo-direkt, Gelb Google und Dunkelgrau manuell. Gestrichelte Balken sind ausstehende Buchungen, gepunktete Balken sind Blockierungen wie Wartung oder Eigennutzung. |
| `2b90b848cb282e8f545cd22639886e9178a71334.mp3` | Ein Klick auf einen Balken öffnet darunter die Detailkarte der Buchung mit Gastname, Zeitraum, Kanal, Status und Personenzahl. Von hier aus kannst du im Admin-Bereich weitere Aktionen für diese Buchung ausführen. |

**Abschnitt: 2. Manuelle Buchung / Blockierung**

| `0c78585e3623cb62779875daa359b02422820dfe.mp3` | Hier wählst du die Wohnung, für die die Buchung oder Blockierung gelten soll. Bei mehreren Wohnungen passt sich die Personenzahl-Auswahl an die Kapazität der gewählten Wohnung an. |
| `8067c3e5f778d8428499be8dfedfc44fef0bbba5.mp3` | Der erste Übernachtungstag. Zusammen mit der Abreise legt dieser Tag den Zeitraum fest, der im Kalender belegt oder gesperrt wird. |
| `ca9d79cc46fc11786b0c67ae2bc8ee535aa3838a.mp3` | Der letzte Tag der Buchung. Die Abreise markiert das Ende des Zeitraums; der Abreisetag selbst bleibt für neue Gäste frei. |
| `050931df7d31fafab3a7b22eb6d394ce999229dd.mp3` | Der Name des Gastes, wie er in der Buchungsliste und in E-Mails erscheint. Bei einer Blockierung kann dieses Feld leer bleiben. |
| `20fd5cc2470ff2afeb73e38590a744c8db28c05f.mp3` | Die E-Mail-Adresse des Gastes. Nur mit dieser Adresse kann das System Anzahlungserinnerungen, Stornobestätigungen und Rechnungen automatisch versenden. |
| `64d2b10132aa28b4d2a637c867a5ba57bbf0c4da.mp3` | Eine optionale Telefonnummer für den Gast. Sie wird in den Buchungsdetails angezeigt, ist aber für das Anlegen einer Buchung nicht erforderlich. |
| `d85c8f9d42465fb9ff3ed459d61ce443c373ba03.mp3` | Wie viele Personen in dieser Buchung übernachten. Die Auswahl berücksichtigt die maximale Kapazität der gewählten Wohnung. |
| `73f1b0b6e09189df0454a3384318854a075a1784.mp3` | 'Bestätigt' legt die Buchung sofort fest an, 'ausstehend' markiert sie als reserviert, bis der Gast zahlt. 'Blockierung' sperrt Tage ohne Gast, etwa für Wartung oder Eigennutzung. |
| `4ee74ea74922035e0957d45fdb912271eee16265.mp3` | Freie Notizen zur Buchung, zum Beispiel der Grund einer Blockierung oder Absprachen mit dem Gast. Die Notizen sind nur im Admin-Bereich sichtbar. |
| `cb018370e2d92a7c4d0bc2470eba157e42b1039d.mp3` | Mit diesem Button prüft das System die Eingaben und trägt die Buchung oder Blockierung in den Kalender ein. Fehler, etwa ein belegter Zeitraum, werden direkt unter dem Formular angezeigt. |
| `ecd52a59bcb5f356b60614c24568ee35c7260551.mp3` | Dieser Button erscheint nur bei einer Blockierung. Er öffnet das Booking.com-Extranet der Wohnung in einem neuen Tab und kopiert den Zeitraum in die Zwischenablage, damit die Sperre dort schnell übernommen werden kann. |

**Abschnitt: 3. Buchungen**

| `02bd5735146abe50c23bbfbc2466e0fe928e12b8.mp3` | Die Liste zeigt alle Buchungen, die neueste zuerst: Referenznummer, Wohnung, Zeitraum, Gast, Gesamtpreis, Buchungsstatus, Zahlungsstatus der Anzahlung und die verfügbaren Aktionen. |
| `f986f42b53d46ddd70f6ff16c07d59b0b671ad3e.mp3` | Der Buchungsstatus reicht von 'Ausstehend' über 'Wartet auf Zahlung' und 'Bestätigt' bis 'Storniert' oder 'Blockiert'. Der Anzahlungsstatus zeigt separat, ob die Anzahlung bereits eingegangen ist. |
| `0ca0fb1f9cf1081882e9461b3d725b498ef18c0e.mp3` | Über die Aktionen einer Buchung lassen sich Details öffnen, der Status ändern, Zahlungen erfassen oder die Buchung storniert werden. |
| `6fef190645b9ea0ec50213c94e6eda777a83d380.mp3` | Zeilen mit abgelaufener Zahlungsfrist werden farblich hinterlegt: Gelb bedeutet, dass eine Erinnerung offen ist. Rot bedeutet, dass die Erinnerung mit Löschfrist bereits gesendet wurde und die Buchung bald automatisch entfällt. |

**Abschnitt: 4. Rechnungen & Zahlungen**

| `84b4aceeb87c2e5c8ec9f035c44632d48c62dd5f.mp3` | Jede erfasste Zahlung wird hier als einfache Rechnung geführt: Rechnungsnummer, Art (Anzahlung oder Abschlusszahlung), Betrag, Zahlungsstatus, Gast, gebuchter Zeitraum und Fälligkeitsdatum. |
| `6a874a31607ef8635bc402bebcf79290a3c25708.mp3` | Der Status zeigt an, ob noch auf die Zahlung gewartet wird, die Anzahlung eingegangen ist oder die Rechnung vollständig bezahlt wurde. |
| `f45658b25532d27ebab383a1ef9075e7e6f081f8.mp3` | Mit dieser Aktion wird eine Rechnung als bezahlt markiert. Der neue Status fließt sofort in die Buchungsliste und in Erinnerungs-E-Mails ein. |
| `f59e92e6566d37de19a0279bd2da6663466b39f7.mp3` | Der CSV-Export lädt alle Rechnungen und Zahlungen als Datei herunter, etwa für die Übergabe an Steuerbüro oder Buchhaltung. |

**Abschnitt: 5. E-Mail- & Rechnungsvorlagen**

| `9e6bf8b1d2ca8a87e62779f86004ece961599e24.mp3` | Hier stehen alle Vorlagen, die das System für den Versand nutzt: Anzahlungs-E-Mail, Storno-E-Mail und die Rechnung. Ein Klick auf eine Karte öffnet sie zum Bearbeiten. |
| `ebdfa5a3e3f9bc6d8daec6d5e7a6876ce8696c80.mp3` | Der Betreff der E-Mail bzw. der Rechnungstitel. Er kann ebenfalls Platzhalter enthalten, die beim Versand durch echte Werte ersetzt werden. |
| `16c2bca3b68bc3b728b987259787e4906b276dec.mp3` | Mit den Buttons Fett, Kursiv, Unterstrichen und Liste formatierst du den Text. Über die Auswahl fügst du Platzhalter wie Gäste-Name, Zeitraum oder Betrag ein, die beim Versand automatisch ersetzt werden. |
| `3d828d4d9922030db5a7ba3e58a6ce2b81f9cb68.mp3` | Der eigentliche Vorlagentext. Er wird für jede automatisch versendete E-Mail und jede erzeugte Rechnung verwendet. |
| `43035f6d41f8d0111d90889b18d2a6b8a9ba9c13.mp3` | Speichern übernimmt die Änderungen sofort. Ab diesem Moment verwenden alle künftigen E-Mails und Rechnungen die neue Vorlage. |

**Abschnitt: 6. Ferienwohnungen**

| `6f8ae9139ad7420b18edd0f2e4c2ac9bcf1759df.mp3` | Name, maximale Gästekapazität und Grundpreis pro Nacht genügen, um eine neue Wohnung anzulegen. Preise und Details lassen sich später jederzeit ergänzen. |
| `accade9bca52f44af2634e702e8e8154f94c4e9a.mp3` | Der Name der Wohnung, so wie er Gästen auf der Website und im Buchungsprozess angezeigt wird. |
| `df1af677d300893992c258bdda28c6bd9e67f7ca.mp3` | Die maximale Anzahl an Gästen. Dieser Wert begrenzt die Personenzahl-Auswahl bei manuellen Buchungen und die Verfügbarkeitsprüfung im Gästebereich. |
| `b5b19afd8c5c1eacc3fb08bb8c67de05b01d4247.mp3` | Der Grundpreis pro Nacht außerhalb von Saisonzeiten. Saisonpreise überschreiben ihn in ihren Zeiträumen. |
| `139788494456ac5795492da2f9bfc2f6870d2cb7.mp3` | Legt die neue Wohnung an. Sie erscheint sofort im Kalender, im Buchungsformular und auf der Website. |
| `4d69477640302431c2e7924e3ea3102c51533398.mp3` | Jede Wohnung wird als Karte mit Name, Kapazität und Grundpreis dargestellt. Alle Verwaltungsaktionen findest du direkt auf der Karte. |
| `211557da073ecc4fd435d4be4a6f2ba4592b7ce4.mp3` | 'Bilder & Galerie' verwaltet Fotos, 'Saisonzeiten' öffnet den Saisonkalender dieser Wohnung, 'Kanäle & Kalender-Export' die Anbindung an Booking.com, FeWo-direkt und Google Kalender. 'Löschen' entfernt die Wohnung mitsamt ihrer Bilder – bestehende Buchungen bleiben erhalten. |

**Abschnitt: 7. Saisonzeiten**

| `b74264937eea281a28cd477b6d9e6fcf0abae3e3.mp3` | Gilt für alle Tage außerhalb von Saisonzeiten, zum Beispiel zwei Nächte in der Nebensaison. Saisonzeiten können einen abweichenden Mindestaufenthalt festlegen. |
| `ee6faa9abd0e9ecac5417f9ce6be3bf74337ee62.mp3` | Mit den Pfeiltasten blätterst du durch die Monate. Die Legende zeigt, welche Farbe zu welcher Saison gehört. |
| `a43a687cb74681e11f05d369aaf969801b9bf180.mp3` | Tage einer Saison sind farbig markiert. Neuen Zeitraum anlegen: einfach mit der Maus über die Tage ziehen (Drag & Drop) – das Saisonformular öffnet sich automatisch. Bestehende Saisons lassen sich per Klick bearbeiten. |
| `073f364af3ecdea09219305a4838d40658431e5d.mp3` | Ein sprechender Name wie 'Hauptsaison' oder 'Weihnachtszeit' hilft bei der Übersicht, wenn eine Wohnung mehrere Saisons besitzt. |
| `8008a0fcd80f5fded76ec948853f0ddef07e2039.mp3` | Der Saisonpreis pro Nacht. Er ersetzt den Grundpreis der Wohnung für alle Tage innerhalb der Saison. |
| `b41f11425eabd2686e4e42bbcf429d745aa87b0f.mp3` | Der Tag, an dem die Saison beginnt. Übernachtet ein Gast genau an diesem Tag, gilt bereits der Saisonpreis. |
| `b2c11a7c641ede55b6aa690ca24f9036f3327f11.mp3` | Der letzte Tag, für den der Saisonpreis noch gilt. Danach greift wieder der Grundpreis bzw. die nächste Saison. |
| `931939b8b65a6160633119d1327364a0159a2af7.mp3` | Optional kann pro Saison eine eigene Endreinigungsgebühr hinterlegt werden. Bleibt das Feld leer, gilt die Endreinigung der Wohnung. |
| `92f4797ffc63cb5fb4e6cfbdf135819f657d73d7.mp3` | Ein saisonabhängiger Mindestaufenthalt, etwa sieben Nächte in der Hauptsaison. Er überschreibt den allgemeinen Mindestaufenthalt innerhalb des Zeitraums. |
| `c0d23b62ba3726afef6d87a562a60fd904e33a31.mp3` | 'Speichern' übernimmt die Saison, 'Abbrechen' verwirft die Eingabe. Bei bestehenden Saisons erscheint zusätzlich ein Löschen-Button, der die Saison aus dem Kalender entfernt. |

**Abschnitt: 8. Admin-Einladungen**

| `d4df9d0d6eb7a91be10d0e84efe5f881097208ae.mp3` | Registrierungen sind nur mit Einladungslink möglich. Hier gibst du die E-Mail-Adresse der Person ein, die als neuer Admin Zugriff erhalten soll. |
| `7c967ceb128cdb194df9fd5195eda3730e9cc47d.mp3` | Versendet einen einmaligen, sieben Tage gültigen Einladungslink per E-Mail. Mit diesem Link kann sich die Person registrieren – ohne Link ist keine Anmeldung möglich. |
| `294b3e4d38cc848ef7dbb891a71f55a1d0fb4f99.mp3` | Zeigt alle Einladungen mit Status und Ablaufdatum. Offene Einladungen können hier jederzeit widerrufen werden. |

**Abschnitt: 9. Betriebseinstellungen**

| `a990e19a28c21f01c0921a194f8fe7aa6fbd5474.mp3` | Schaltet die Teilzahlung per Überweisung aktiv. Neue Buchungen über die Website stehen dann zunächst auf wartet auf Zahlung, bis die Anzahlung geleistet ist. |
| `ff3b799c178d043c9dbde6ef239a5dbfa225e6b1.mp3` | Legt fest, wie viel Prozent des Buchungspreises als Anzahlung fällig sind. Der Betrag wird automatisch berechnet und in der Anzahlungsmail genannt. |
| `df7176b5702d21f1825379049d6179c9266cb2cf.mp3` | Wie viele Tage der Gast Zeit hat, die Anzahlung zu leisten. Läuft die Frist ab, erscheint die Buchung gelb hinterlegt; nach der gesendeten Löschfrist-Erinnerung rot. |
| `991ed36fa96c6d27e001da62a70c7f3d2d4c6c03.mp3` | Bestimmt die Löschfrist in Tagen nach der Zahlungserinnerung. Läuft sie ab, wird die Buchung automatisch storniert und der Zeitraum wieder freigegeben. |
| `ece20309433619f4eb9e14ff16022cbaa74bdc0c.mp3` | Legt fest, ob manuell angelegte Buchungen von der Anzahlungspflicht ausgenommen sind oder ebenfalls eine Anzahlung erhalten. |
| `c29d74dfd45b4268280739411dfe4be0f3c326fa.mp3` | Hier hinterlegst du die Bankverbindung für Überweisungen: Kontoinhaber, IBAN, BIC und einen Hinweis zum Verwendungszweck. Diese Angaben erscheinen in den Anzahlungsmails und Rechnungen. |
| `4bf790434c8f95be052c01f3d3b53309bc41eee6.mp3` | Die Storno-Staffel als Liste: Ab einer bestimmten Anzahl von Tagen vor Anreise fällt ein Prozentsatz des Reisepreises an. Frühere Stornierungen sind kostenlos, null Tage bedeuten jederzeit. |
| `7790c0758a33ea627e6c5544337f04cf337434d3.mp3` | Jede Einstellung wird mit ihrem eigenen Speichern-Button übernommen und gilt sofort für alle neuen Buchungen. E-Mail- und Infrastruktur-Einstellungen bleiben bewusst in der Server-Konfiguration. |
