# Wartung über GitHub Actions (maintenance.yml)

Es gibt **keine IONOS-Cronjobs** und **keine öffentliche Wartungs-API**. Wiederkehrende
Aufgaben laufen über den Workflow „Maintenance (IONOS)“ (`.github/workflows/maintenance.yml`)
per SSH auf dem Webspace. Verwendet ausschließlich Repository Secrets (kein Environment).

## Aufgaben und Zuordnung

| Aufgabe | Command | Intervall |
|---|---|---|
| Kalender-Synchronisation | `app:sync-calendars` | alle 15 Minuten |
| Zahlungsbearbeitung | `app:process-payments` | alle 15 Minuten |
| Token-Bereinigung | `app:purge-tokens` | täglich, 03:35 (UTC) |
| Healthcheck | `GET /health` | alle 15 Minuten |
| Cache-Warmup | `php bin/console cache:warmup` | nach jedem Deployment (deploy.yml) |
| Datenbankmigration | `php bin/console doctrine:migrations:migrate` | bei jedem Deployment (deploy.yml) |
| Admin-Beförderung | `app:promote-admin <email>` | manuell (nicht Teil der Wartung) |
| Datenbankbackup | `app:db-backup --keep=14` | bei jedem Deployment vor der Migration |

Die Commands existieren bereits im Projekt: `src/Command/SyncCalendarsCommand.php`,
`src/Command/ProcessPaymentsCommand.php`, `src/Command/PurgeTokensCommand.php`,
`src/Command/PromoteAdminCommand.php`; neu ist `src/Command/BackupDatabaseCommand.php`
(`app:db-backup`).

## Auslösung

- **Schedule** (nur Standardbranch): `*/15 * * * *` (Sync, Zahlungen, Healthcheck),
  `35 3 * * *` (Token-Bereinigung)
- **Manueller Dispatch**: Actions → Maintenance (IONOS) → Run workflow → Auswahl `task`:
  `all`, `sync-calendars`, `process-payments`, `purge-tokens`, `healthcheck` – jede Aufgabe
  ist einzeln ausführbar

## Zuverlässigkeit

GitHub Actions Schedule ist **kein Echtzeit-Scheduler**: Läufe können sich um Minuten
verschieben oder bei Wartungsarbeiten ausfallen. Deshalb gilt:

- **Kein Datenverlust durch versäumte Läufe**: Jeder Command holt beim nächsten Lauf alles
  nach, was inzwischen fällig wurde (`app:sync-calendars` synchronisiert alle aktiven Zimmer,
  `app:process-payments` verarbeitet *alle* fälligen Buchungen unabhängig vom Laufzeitpunkt,
  `app:purge-tokens` löscht *alle* abgelaufenen Tokens).
- **Keine doppelten Zahlungen/Erinnerungen/Stornierungen**:
  - Der Workflow nutzt `concurrency: ionos-maintenance` – parallele Läufe werden gequeued,
    nie gleichzeitig ausgeführt.
  - Zusätzlich sichern Symfony-Locks (`flock` über `LOCK_DSN`) die Commands
    `app:process-payments` und `app:sync-calendars` gegen überlappende Ausführungen.
  - Die Fachlogik selbst ist idempotent: eine Erinnerung wird nur gesetzt, wenn
    `depositReminderSentAt` noch leer ist (`PaymentService::sendReminderIfNeeded()`), und eine
    Storno nur, wenn die Buchung noch `wait_for_pay` ist (`PaymentService::cancelIfNeeded()`).
    Der Sync überspringt Zimmer mit Sync jünger als 15 Minuten (`--force` umgeht dies).
- **Fehler Sichtbarkeit**: SSH-Exit-Codes brechen den Job ab; ein Fehlschlag erscheint rot in
  GitHub Actions und in den Benachrichtigungen. Der Healthcheck-Job schlägt fehl, wenn
  `/health` nicht `healthy` liefert.

## Fehlerdiagnose

```bash
gh run list --workflow "Maintenance (IONOS)" --repo Jens-Smit/HotelManagementSystem --limit 10
gh run view <run-id> --repo Jens-Smit/HotelManagementSystem --log-failed
```

Serverseitig (SSH):

```bash
cd ~/hms
tail -50 var/log/prod.log
APP_ENV=prod php bin/console app:sync-calendars      # manueller Testlauf
APP_ENV=prod php bin/console app:process-payments
```

## Manueller Lauf einer einzelnen Aufgabe

GitHub: Actions → Maintenance (IONOS) → Run workflow → `task` = z. B. `purge-tokens`.

CLI (SSH):

```bash
cd ~/hms && APP_ENV=prod php bin/console app:purge-tokens
```
