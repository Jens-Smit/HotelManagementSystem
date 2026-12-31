# Deployment-Ablauf (GitHub Actions → IONOS)

## Übersicht

Ein Push auf den Produktionsbranch `main` (oder ein manueller Start per `workflow_dispatch`)
löst automatisch folgende Kette aus (`.github/workflows/deploy.yml`):

1. **CI-Gate**: Der Deploy-Workflow wartet auf den CI-Lauf („Symfony Tests“) desselben Commits.
   Endet die CI ohne Erfolg, wird **nicht** deployed.
2. **Pflichtwerte prüfen**: Fehlende Repository Secrets/Variables → Abbruch mit klarer Fehlermeldung.
3. **Produktionsbuild**: `composer install --no-dev --optimize-autoloader`, `asset-map:compile`,
   Bereinigung des Artefakts (keine Dev-Dateien, keine Secrets, kein `.env`).
4. **SSH** mit Private Key und verifiziertem Host-Key (`StrictHostKeyChecking=yes`).
5. **Zielpfad-Validierung**: `IONOS_PROJECT_ROOT` muss eine bestehende Installation (`composer.json`)
   oder ein leeres Verzeichnis sein – sonst Abbruch ohne Löschung.
6. **Server-Preflight**: PHP-CLI (`IONOS_PHP_BIN`), PHP-Erweiterungen, Schreibrechte,
   Symfony-Console.
7. **SFTP-Upload** via lftp-Mirror (nur innerhalb des validierten Zielpfads; persistente
   Daten ausgeschlossen).
8. **Produktionskonfiguration** `.env.local` wird aus Repository Secrets über SSH-STDIN erzeugt
   (0600, atomarer Ersatz; kein Secret in Kommandozeile oder Log).
9. **JWT-Prüfung**, **DB-Verbindungstest**, **DB-Backup** (`app:db-backup --keep=14`).
10. **Cache leeren → Migrationen → Cache-Warmup** über SSH (IONOS-PHP-CLI).
11. **Healthcheck** `GET $APP_BASE_URL/health` muss `healthy` liefern.
12. **Dokumentation**: Commit + Zeitpunkt in `var/deployments.log` und GitHub Step-Summary.

Schlägt ein Schritt fehl, schlägt der Workflow fehl. Vor dem Backup wird nicht migriert,
nach einem fehlgeschlagenen Upload wird nichts gelöscht.

## Auslöser

| Ereignis | Verhalten |
|---|---|
| Push auf `main` | CI läuft; Deploy startet automatisch **nach** erfolgreicher CI desselben Commits |
| `workflow_dispatch` (Actions → Deploy to IONOS → Run workflow) | Gleiches Verhalten; CI des Commits muss erfolgreich sein |
| Push auf Feature-Branch | Nur CI, **kein** Deployment |

## Verwendete GitHub-Konfiguration

Ausschließlich **Repository Secrets** (keine Environment Secrets, kein Environment):
`IONOS_SSH_HOST`, `IONOS_SSH_PORT`, `IONOS_SSH_USER`, `IONOS_SSH_PRIVATE_KEY`,
`IONOS_SSH_HOST_KEY`, `APP_SECRET`, `DATABASE_URL`, `MAILER_DSN` – Details:
[github-secrets.md](github-secrets.md).

Repository Variables (nicht geheim): `APP_BASE_URL`, `PHP_VERSION`, `IONOS_PROJECT_ROOT`,
`IONOS_DOCUMENT_ROOT`, `IONOS_PHP_BIN`, `DEPLOY_BRANCH`, `DEPLOY_METHOD`, `TIMEZONE` sowie
optional `BOOKING_FAIL_STRATEGY`, `CORS_ALLOW_ORIGIN`, `FRONTEND_URL`.

## Vom Deployment ausgeschlossen (persistent)

- `config/jwt/` (JWT-Schlüssel)
- `var/` (Cache, Logs, Backups, `deployments.log`, Locks)
- `public/uploads/` (persönliche Daten, Zimmerbilder)
- `.env*` wird vom Artefakt entfernt bzw. beim Mirror ausgeschlossen; die serverseitige
  `.env.local` wird gezielt aus Secrets **neu erzeugt** (konsistent bei jedem Deployment)

## Löschschutz und Deployment-Sperre

- lftp `mirror --reverse --delete` läuft ausschließlich nach Zielpfad-Validierung; ausgeschlossene
  Verzeichnisse werden von Löschungen nie berührt.
- `concurrency: ionos-production-deploy` ohne `cancel-in-progress`: parallelaufende Deployments
  werden gequeued, ein laufendes Deployment wird nicht abgebrochen. Wartungsläufe haben eine
  eigene Gruppe (`ionos-maintenance`); zusätzlich sichern Symfony-Locks
  (`app:sync-calendars`, `app:process-payments`) die Commands selbst ab.

## PHP-CLI auf IONOS

IONOS kann für PHP-CLI eine andere Version als für den Webserver bereitstellen. Der Workflow
verwendet daher nicht ungeprüft `php`, sondern den Aufruf aus der Variable `IONOS_PHP_BIN`
(Standard `php`). Der Preflight-Schritt prüft Version, Erweiterungen und Console-Ausführbarkeit
und bricht bei Abweichungen ab. Ermittlung des korrekten Aufrufs:
[ionos-setup.md](ionos-setup.md), Abschnitt PHP-CLI.

## Healthcheck

Endpoint: `GET /health` (Route `health_check`, `src/Controller/HealthCheckController.php`).
- `200` + `{"status":"healthy","database":"connected"}` → Deployment erfolgreich
- `503` + `"status":"unhealthy"` → Workflow schlägt fehl
- Der Endpunkt gibt keine Zugangsdaten, SQL-Fehlerdetails oder Stacktraces aus.

## Rollback

Siehe [backup-restore.md](backup-restore.md): Vor jeder Migration liegt ein DB-Backup in
`var/backups/`; die vorherige Anwendungsversion wird als Deployment des vorherigen Commits
wiederhergestellt. Ein Code-Rollback allein stellt keine Datenbankmigration zurück.

## Manuelles Deployment

```bash
gh workflow run "Deploy to IONOS" --repo Jens-Smit/HotelManagementSystem --ref main
```
Voraussetzung: erfolgreiche CI für den aktuellen `main`-Commit (sonst bricht der Gate-Schritt
mit klarer Meldung ab).
