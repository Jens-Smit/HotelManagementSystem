# Produktions-Checkliste (HotelManagementSystem auf IONOS)

Abnahmekriterien vor und nach dem ersten Live-Deployment.

## IONOS (vor dem ersten Deployment)

- [ ] SSH-Zugang aktiviert, Host, Port und Benutzer notiert
- [ ] Deploy-Public-Key bei IONOS hinterlegt, `ssh -i ~/.ssh/hms-deploy ...` erfolgreich
- [ ] SSH-Host-Key ermittelt, Fingerprint gegen IONOS-Quelle verifiziert, als `IONOS_SSH_HOST_KEY` hinterlegt
- [ ] MariaDB-Datenbank angelegt (Name, Host, Benutzer, Passwort, exakte Version notiert)
- [ ] Verzeichnis `~/hms` angelegt, `IONOS_PROJECT_ROOT` in GitHub als absolute Pfad-Variable hinterlegt
- [ ] Document Root der Domain zeigt auf `hms/public`
- [ ] SSL-Zertifikat aktiv, HTTPS erzwingen/Umleitung aktiv
- [ ] PHP >= 8.2 mit `pdo_mysql`, `intl`, `gd`, `mbstring`, `xml`, `curl`
- [ ] `.env.local` auf dem Server angelegt: `APP_ENV=prod`, `APP_DEBUG=0`, `APP_SECRET`,
      `DATABASE_URL`, `MAILER_DSN`, `HTTPS_ONLY=true`, `SECURE_COOKIES=true`, `JWT_PASSPHRASE`
      sowie `CORS_ALLOW_ORIGIN`, `FRONTEND_URL`, `BOOKING_FAIL_STRATEGY=closed`
- [ ] JWT-Schlüssel auf dem Server erzeugt (`lexik:jwt:generate-keypair`), `chmod 600`

## GitHub (Repository Secrets, kein Environment)

- [ ] Repository Secrets hinterlegt (Settings → Secrets and variables → Actions):
      `IONOS_SSH_HOST`, `IONOS_SSH_USER`, `IONOS_SSH_PRIVATE_KEY`, `IONOS_SSH_HOST_KEY`,
      `APP_SECRET`, `DATABASE_URL`, `MAILER_DSN`
      (optional `IONOS_SSH_PORT`, `IONOS_SFTP_HOST/PORT/USER/TARGET`, `JWT_PASSPHRASE`)
- [ ] Variables hinterlegt: `APP_BASE_URL`, `PHP_VERSION`, `IONOS_PROJECT_ROOT`,
      `IONOS_DOCUMENT_ROOT`, `IONOS_PHP_BIN`, `DEPLOY_BRANCH`, `DEPLOY_METHOD`, `TIMEZONE`
      (optional `BOOKING_FAIL_STRATEGY`, `CORS_ALLOW_ORIGIN`, `FRONTEND_URL`)
- [ ] Keine Secrets im Repository, keine in Workflow-Logs (durch Deployment-Konfigurationstest abgesichert)

## Nach dem ersten Deployment

- [ ] Workflow „Deploy to IONOS“ komplett grün (inkl. Backup-, Migrations-, Healthcheck-Schritt)
- [ ] `curl -fsS https://<domain>/health` → `{"status":"healthy",...}`
- [ ] `var/deployments.log` enthält Commit und Zeitstempel
- [ ] `.env.local` nicht überschrieben, `chmod 600`; `config/jwt/` unangetastet; `public/uploads/` unangetastet
- [ ] Startseite und ein Zimmer-Detail aufrufbar, Assets geladen (kein 404 auf `/assets/*`)
- [ ] HTTP → HTTPS-Umleitung funktioniert
- [ ] Testbuchung durchgeführt, Bestätigungs-E-Mail empfangen
- [ ] Teststornierung durchgeführt
- [ ] Login (JWT) funktioniert, Admin-Registrierung ggf. mit `SETUP_TOKEN` geschützt
- [ ] iCal-Sync für ein Zimmer über Maintenance-Workflow (Dispatch `sync-calendars`) erfolgreich
- [ ] Maintenance-Workflow Dispatch `process-payments` grün
- [ ] Maintenance-Workflow Dispatch `purge-tokens` grün
- [ ] Automatische Schedule-Läufe in Actions sichtbar (max. 15 Minuten später)
- [ ] Backup in `var/backups/` vorhanden und heruntergeladen/verifiziert

## Regelmäßig (Betrieb)

- [ ] Actions-Übersicht auf rote Läufe prüfen
- [ ] Backups extern sichern (Download `var/backups/`, `public/uploads/`)
- [ ] `composer audit` aus der CI beachten
- [ ] Nach IONOS-Datenbank-Upgrades: `DATABASE_SERVER_VERSION` und `serverVersion` in der
      `DATABASE_URL` aktualisieren
