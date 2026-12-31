# GitHub Repository Secrets und Variables (HotelManagementSystem → IONOS)

Alle Werte werden im IONOS-Kundenkonto bzw. beim Mailanbieter ermittelt und **direkt in GitHub**
hinterlegt. Es werden ausschließlich **Repository Secrets** verwendet – **keine** GitHub
Environments, keine Environment Secrets, keine Environment Variables.

Anlegen: Repository → **Settings** → **Secrets and variables** → **Actions**:
- Tab **Secrets** → `New repository secret`
- Tab **Variables** → `New repository variable**

Kein Zugangsdatum wird im Chat, im Repository oder in Build-Artefakten gespeichert.

## 1. Secrets (erforderlich)

### SSH / SFTP

| Secret | Inhalt |
|---|---|
| `IONOS_SSH_HOST` | SSH-Hostname des IONOS-Webspaces |
| `IONOS_SSH_PORT` | SSH-Port (optional, Standard `22`) |
| `IONOS_SSH_USER` | SSH-/SFTP-Benutzername |
| `IONOS_SSH_PRIVATE_KEY` | Privater Ed25519-Key des Deploy-Schlüssels (`~/.ssh/hms-deploy`) |
| `IONOS_SSH_HOST_KEY` | Verifizierte Host-Key-Zeile(n) aus `ssh-keyscan` |

### SFTP (optional, falls SFTP separat konfiguriert)

| Secret | Inhalt |
|---|---|
| `IONOS_SFTP_HOST` | SFTP-Host (Fallback: `IONOS_SSH_HOST`) |
| `IONOS_SFTP_PORT` | SFTP-Port (Fallback: `IONOS_SSH_PORT`) |
| `IONOS_SFTP_USER` | SFTP-Benutzer (Fallback: `IONOS_SSH_USER`) |
| `IONOS_SFTP_TARGET` | Absoluter Deployment-Pfad (Fallback, falls Variable `IONOS_PROJECT_ROOT` fehlt) |

SSH und SFTP nutzen bei IONOS denselben Host und Benutzer; die Workflows verwenden gemeinsame
Werte und greifen nur auf die SFTP-Secrets zurück, wenn sie tatsächlich gesetzt sind.
Passwortauthentifizierung wird **nicht** benötigt (SSH-Key-Auth ist Standard); ein Secret
`IONOS_SFTP_PASSWORD` wird nicht verwendet.

### Symfony / Anwendung

| Secret | Inhalt |
|---|---|
| `APP_SECRET` | 64 Hex-Zeichen: `php -r "echo bin2hex(random_bytes(32));"` |
| `DATABASE_URL` | Siehe Abschnitt 4 |
| `MAILER_DSN` | Siehe Abschnitt 6 |

### JWT (Analyse der vorhandenen Implementierung)

Das Projekt nutzt LexikJWTAuthenticationBundle mit Datei-basierten Keys
(`config/packages/lexik_jwt_authentication.yaml`: `JWT_SECRET_KEY`/`JWT_PUBLIC_KEY` zeigen auf
`config/jwt/*.pem`) und der Passphrase `JWT_PASSPHRASE`. Die Schlüssel liegen persistent auf dem
Server und werden vom Deployment ausgeschlossen. Daraus folgt:

| Secret | Erforderlich? | Inhalt |
|---|---|---|
| `JWT_PASSPHRASE` | Nur bis zum ersten KeyPair | Passphrase; der Deploy erzeugt fehlende Schlüssel automatisch. Danach optional |
| `JWT_PRIVATE_KEY_BASE64` / `JWT_PUBLIC_KEY_BASE64` | **Nicht erforderlich** | Nicht verwendet – Keys entstehen auf dem Server |

### Externe Dienste (optional, nur bei tatsächlicher Verwendung)

| Secret | Verwendung |
|---|---|
| `OPENAI_API_KEY`, `ELEVENLABS_API_KEY` | Nur für `app:generate-help-tts-audio` (TTS). Ohne diese Secrets läuft Deployment und Wartung normal; der TTS-Command wird schlicht nicht genutzt |

Nicht verwendete Dienste blockieren nichts.

## 2. Variables (nicht geheim)

| Variable | Beispiel | Zweck |
|---|---|---|
| `APP_BASE_URL` | `https://fewo.example.de` | Healthcheck (Deployment + Wartung) |
| `PHP_VERSION` | `8.2` | PHP-Version im Build-Runner |
| `IONOS_PROJECT_ROOT` | `/homepages/<kd>/<id>/htdocs/hms` | Absoluter App-Pfad auf dem Webspace (primärer Deploy-Pfad) |
| `IONOS_DOCUMENT_ROOT` | `/homepages/<kd>/<id>/htdocs` | IONOS-Webroot (Dokumentation/Kontrolle) |
| `IONOS_PHP_BIN` | `php` oder `/usr/bin/php8.2` | PHP-CLI-Aufruf auf dem Server (Preflight prüft ihn) |
| `DEPLOY_BRANCH` | `main` | Dokumentation des Produktionsbranches (Deploy-Trigger ist Push auf `main`) |
| `DEPLOY_METHOD` | `ssh_sftp` | Dokumentation der Methode |
| `TIMEZONE` | `Europe/Berlin` | Zeitangaben in Workflows |
| `BOOKING_FAIL_STRATEGY` | `closed` | Schreibweise in `.env.local` (Standard `closed`) |
| `CORS_ALLOW_ORIGIN` | `https://fewo.example.de` | Optional, in `.env.local` |
| `FRONTEND_URL` | `https://fewo.example.de` | Optional, in `.env.local` |

`IONOS_PROJECT_ROOT` muss ein absoluter Pfad sein und darf nicht `/` sein. Der Workflow bricht ab,
wenn der Pfad ungültig ist oder das Zielverzeichnis weder `composer.json` enthält noch leer ist.

## 3. Secret-Validierung im Deployment

Der Schritt „Pflicht-Konfiguration prüfen“ bricht mit einer verständlichen Fehlermeldung ab,
wenn eines der Pflicht-Secrets/Variables fehlt. Es werden **keine Secret-Werte** in
Fehlermeldungen oder Logs ausgegeben. SSH-Host/Benutzer, Zielpfad, PHP-CLI, Erweiterungen,
Schreibrechte, DB-Verbindung und Console werden vor dem Upload geprüft (Preflight).

## 4. DATABASE_URL erzeugen

```
mysql://BENUTZER:PASSWORT@HOST:3306/DATENBANK?serverVersion=mariadb-X.Y.Z&charset=utf8mb4
```

- Sonderzeichen URL-encodieren (`@` → `%40`, `:` → `%3A`, `/` → `%2F`, …)
- Tatsächliche IONOS-MariaDB-Version mit Präfix `mariadb-`
- Der Wert wird pro Deployment in die serverseitige `.env.local` geschrieben (SSH-STDIN, 0600)

## 5. APP_SECRET erzeugen

```bash
php -r "echo bin2hex(random_bytes(32));"
```
Als Secret `APP_SECRET` hinterlegen (der Deploy schreibt ihn in `.env.local`).

## 6. MAILER_DSN erzeugen

```
smtp://ABSENDER%40fewo.example.de:PASSWORT@smtp.ionos.de:587
```
IONOS SMTP nutzt STARTTLS auf Port 587; Benutzer und Passwort URL-encoden.

## 7. Schutz der Secrets – technische Garantien der Workflows

- Secrets werden ausschließlich über `env:` in Schritte gereicht, nie per `echo` ausgegeben,
  nie als Kommandozeilenargument an entfernte Commands
- Die `.env.local`-Übertragung läuft über SSH-STDIN aus einer temporären Datei (0600) im Runner;
  die temporäre Datei wird danach gelöscht
- Der Produktionsbuild im Runner nutzt bewusst Platzhalter (`APP_SECRET=build-time-placeholder`,
  `DATABASE_URL=sqlite:///:memory:`); echte Werte stehen nur serverseitig in `.env.local`
- Der Test `tests/Unit/Deployment/DeploymentConfigurationTest.php` prüft u. a.: kein `echo`
  von Secrets, Pflichtwert-Abbruch, Host-Key-Verifikation, keine GitHub Environments
