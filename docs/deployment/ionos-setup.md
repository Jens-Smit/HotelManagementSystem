# IONOS Webhosting – Setup (HotelManagementSystem)

Diese Anleitung beschreibt die einmalige Einrichtung des IONOS-Webhostings für HotelManagementSystem.
Die Zugangsdaten und Secrets werden vom Betreiber eingerichtet – niemals im Repository gespeichert.

## 1. Voraussetzungen

- IONOS Webhosting-Paket mit SSH-Zugang (im IONOS-Kundenkonto unter **SFTP & SSH** aktivierbar)
- PHP >= 8.2 mit den Erweiterungen `mbstring`, `xml`, `ctype`, `iconv`, `intl`, `pdo_mysql`, `gd`, `curl`
- MariaDB-Datenbank (IONOS-Kundenkonto → **Datenbanken**)
- Domain mit SSL-Zertifikat (IONOS-Kundenkonto → **Domains & SSL**)

## 2. Verzeichnisstruktur auf dem Webspace

Die Symfony-Anwendung liegt **außerhalb** des öffentlichen Webroots. Das IONOS-Stammverzeichnis
des Webspaces (meist `~/` bzw. `/homepages/<kd>/<id>/htdocs`) enthält:

```
IONOS Webspace (z. B. /homepages/<kd>/<id>/htdocs)
│
├── hms/                  <- IONOS_PROJECT_ROOT (nicht öffentlich erreichbar)
│   ├── bin/                   <- bin/console (per Deploy hochgeladen)
│   ├── config/                inkl. config/jwt/ (persistent, nicht im Deploy enthalten)
│   ├── migrations/
│   ├── public/                <- einziger öffentlich erreichbarer Bereich (Document Root)
│   │   ├── index.php
│   │   ├── .htaccess          (symfony/apache-pack)
│   │   ├── assets/            (kompilierte Produktionsassets, Teil des Deploys)
│   │   └── uploads/           (persistente Uploads, NICHT Teil des Deploys)
│   ├── src/
│   ├── templates/
│   ├── translations/
│   ├── vendor/                (Composer --no-dev, im Runner gebaut und hochgeladen)
│   ├── var/                   (cache, log, backups, deployments.log – persistent)
│   ├── .env.local             (Produktionskonfiguration, persistent, chmod 600)
│   ├── composer.json
│   └── importmap.php
│
└── public_html/               <- IONOS-Standard-Webroot (bleibt leer, siehe Schritt 4)
```

Hintergrund: Auf IONOS Managed-Webspace kann das physische App-Verzeichnis nicht außerhalb des
Webspace-Stammverzeichnisses liegen. Der Schutz entsteht dadurch, dass ausschließlich
`hms/public/` über die Domain erreichbar ist (Document Root, siehe Schritt 4). Alle
sensiblen Dateien (`.env.local`, `config/jwt/`, `var/`) liegen außerhalb von `public/` und sind
damit über HTTP nicht erreichbar.

## 3. Verzeichnisse einmalig anlegen (SSH)

```bash
ssh <BENUTZER>@<SSH_HOST> -p <PORT>
mkdir -p ~/hms
mkdir -p ~/hms/var/{cache,log,lock,backups}
mkdir -p ~/hms/public/uploads
mkdir -p ~/hms/config/jwt
```

Das erste Deployment prüft `IONOS_PROJECT_ROOT`: Existiert das Verzeichnis nicht, bricht der
Workflow ab. Enthält es weder `composer.json` noch ist es leer, bricht der Workflow ebenfalls ab
(Schutz vor Löschoperationen im falschen Verzeichnis).

## 4. Document Root auf public/ ausrichten

Im IONOS-Kundenkonto unter **Domains & SSL**:

1. Domain auswählen → **Zielverzeichnis** (Document Root) setzen auf: `hms/public`
2. SSL-Zertifikat aktivieren (IONOS stellt Let's Encrypt bzw. IONOS-Zertifikate bereit)
3. HTTPS erzwingen / HTTP auf HTTPS umleiten

Prüfung:

```bash
curl -I https://<domain>/          # muss hms/public bedienen
curl -fsS https://<domain>/health  # nach erstem Deployment: {"status":"healthy",...}
```

Sollte das IONOS-Paket das Zielverzeichnis nicht änderbar sein (fester Webroot `public_html/`),
alternativ als Fallback eine `.htaccess` in `public_html/` anlegen, die alles nach
`../hms/public/` umleitet – und dies hier dokumentieren. Die primäre Lösung ist das
Zielverzeichnis.

## 5. PHP-Konfiguration (IONOS-Kundenkonto → PHP)

- PHP-Version: mindestens 8.2 (gleiche Version wie GitHub Variable `PHP_VERSION`)
- `memory_limit` >= 256M (Doctrine-Migrationen)
- PHP-Erweiterungen prüfen: `php -m` über SSH

## 6. Datenbank anlegen (IONOS-Kundenkonto → Datenbanken)

1. Neue MariaDB-Datenbank erstellen; Name, Host, Benutzer, Passwort und **exakte MariaDB-Version** notieren.
2. Daraus die `DATABASE_URL` bauen (siehe [github-secrets.md](github-secrets.md), Abschnitt DATABASE_URL).
3. Die Version zusätzlich als GitHub Variable `DATABASE_SERVER_VERSION` hinterlegen
   (z. B. `mariadb-10.6.19`), da `config/packages/doctrine.yaml` sie für die DBAL-Konfiguration nutzt.

## 7. SSH-Zugang für GitHub Actions

1. Lokal einen separaten Deploy-Schlüssel erzeugen (kein Leerzeichen im Dateinamen):
   ```bash
   ssh-keygen -t ed25519 -C "github-actions-hms" -f ~/.ssh/hms-deploy
   ```
2. Public Key (`hms-deploy.pub`) bei IONOS hinterlegen (Kundenkonto → SFTP & SSH).
3. Verbindung testen:
   ```bash
   ssh -i ~/.ssh/hms-deploy <BENUTZER>@<SSH_HOST> -p <PORT> 'echo ok'
   ```
4. SSH-Host-Key des IONOS-Servers ermitteln und den Fingerprint gegen eine vertrauenswürdige
   IONOS-Quelle prüfen, danach die Host-Key-Zeile als GitHub Secret `IONOS_SSH_HOST_KEY` hinterlegen:
   ```bash
   ssh-keyscan -p <PORT> <SSH_HOST>
   ```
   Der unverifizierte Output von `ssh-keyscan` allein reicht nicht – erst nach Fingerabgleich
   übernehmen (siehe [github-secrets.md](github-secrets.md)).

Der private Schlüssel wird ausschließlich als GitHub Secret `IONOS_SSH_PRIVATE_KEY` hinterlegt
und niemals im Chat, im Repository oder in Artefakten übertragen.

## 8. Produktionskonfiguration .env.local

Die Datei `~/hms/.env.local` wird **vom Deployment automatisch aus den GitHub Repository
Secrets erzeugt** (Schritt „Produktionskonfiguration aus Secrets erstellen“): Übertragung per
SSH-STDIN, Dateirechte `0600`, atomarer Ersatz, bei jedem Deployment konsistent. Manuelle
Anpassungen an dieser Datei werden beim nächsten Deployment überschrieben – Werte gehören in
die Secrets/Variables, nicht auf den Server.

Benötigte Secrets: `APP_SECRET`, `DATABASE_URL`, `MAILER_DSN` ( optional `JWT_PASSPHRASE`
bis zum ersten KeyPair). Siehe [github-secrets.md](github-secrets.md).

Der Deploy schreibt mindestens:

```dotenv
APP_ENV=prod
APP_DEBUG=0
APP_SECRET=<aus Secret>
DATABASE_URL=<aus Secret>
MAILER_DSN=<aus Secret>
HTTPS_ONLY=true
SECURE_COOKIES=true
LOCK_DSN=flock
UPLOAD_DIRECTORY=public/uploads
BOOKING_FAIL_STRATEGY=closed   # Variable, Standard closed
CORS_ALLOW_ORIGIN=...          # optional, aus Variable
FRONTEND_URL=...               # optional, aus Variable
JWT_PASSPHRASE=...             # optional, aus Secret
```

JWT-Schlüssel: fehlen `config/jwt/private.pem`/`public.pem`, erzeugt der Deploy das KeyPair
automatisch aus dem Secret `JWT_PASSPHRASE` (ansonsten Abbruch mit Hinweis). Danach bleiben
die Schlüssel persistent vom Deployment ausgeschlossen.

## 8a. PHP-CLI ermitteln (IONOS)

IONOS stellt für Webserver und CLI teils unterschiedliche PHP-Versionen bereit. Der Workflow
nutzt daher den Aufruf aus der Variable `IONOS_PHP_BIN` (Standard `php`) statt ungeprüft `php`
und prüft im Preflight Version, Erweiterungen und die Symfony Console.

Ermittlung über SSH:

```bash
which php; php -v            # Standard-CLI
ls /usr/bin/php*             # verfuegbare Versionen (z. B. php8.2)
/usr/bin/php8.2 -v           # gewuenschte Version
/usr/bin/php8.2 -m           # Erweiterungen pruefen
```

Fund notieren und als Variable `IONOS_PHP_BIN` hinterlegen (z. B. `/usr/bin/php8.2`).
Der Preflight-Schritt des Deploy prüft: `pdo_mysql`, `intl`, `mbstring`, `xml`, `ctype`,
`iconv`, `gd`, `curl`.

## 9. Cronjobs

Es werden **keine IONOS-Cronjobs** benötigt. Wiederkehrende Wartungsaufgaben laufen über
GitHub Actions (`maintenance.yml`, siehe [maintenance.md](maintenance.md)) über SSH.

## 10. Nächste Schritte

- [github-secrets.md](github-secrets.md) – Secrets und Variables in GitHub anlegen
- [deployment-process.md](deployment-process.md) – Ablauf des Deployments
- [production-checklist.md](production-checklist.md) – Abnahme vor dem Livegang
