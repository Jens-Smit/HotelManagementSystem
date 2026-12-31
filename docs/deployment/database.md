# Datenbank (IONOS MariaDB)

## Konfiguration

`config/packages/doctrine.yaml` nutzt als MariaDB-Standardversion `10.4.32` und kann über zwei
Wege angepasst werden:

1. **`DATABASE_URL`** (serverseitige `.env.local` bzw. GitHub Secret):
   ```
   mysql://<user>:<pass>@<host>:3306/<db>?serverVersion=mariadb-10.6.19&charset=utf8mb4
   ```
   Der Präfix `mariadb-` aktiviert den MariaDB-Modus von Doctrine DBAL.
2. **Variable `DATABASE_SERVER_VERSION`** (GitHub Variable, z. B. `mariadb-10.6.19`) – wirkt
   als Fallback, wenn die URL keinen `serverVersion`-Parameter enthält.

Die tatsächlich gebuchte IONOS-MariaDB-Version ist im Kundenkonto ablesbar und muss für
beide Stellen verwendet werden.

## Migrationen

- **Produktionsmigrationen laufen ausschließlich über SSH** im Deployment
  (`deploy.yml`, Schritt „Datenbankmigrationen ausführen“):
  ```bash
  cd $IONOS_PROJECT_ROOT && APP_ENV=prod php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
  ```
- Ein Fehler der Migration bricht das Deployment ab (Datenbankfehler = fehlgeschlagenes
  Deployment). Vorher wurde automatisch ein Backup erstellt (`app:db-backup --keep=14`).
- **Fixtures werden nie in Produktion geladen** (`doctrine:fixtures:load` läuft nur in CI/Tests
  bzw. über `--env=test`).

## Testabdeckung für Migrationen (CI, `.github/workflows/tests.yml`)

1. **Leere Datenbank**: Die CI erstellt die Testdatenbank frisch und führt
   `doctrine:migrations:migrate --env=test` aus – das entspricht einem Erstdeployment auf
   leerer Datenbank.
2. **Bestandsdaten**: Die CI lädt nach der Migration Fixtures und läuft anschließend die
   vollständige PHPUnit-Suite (Buchungs-, Storno- und Zahlungslogik) gegen diese Daten.
3. **Wiederholbarkeit**: `--allow-no-migration` und idempotente Migrations-Implementierungen
   (siehe `migrations/`, z. B. information_schema-basierte Index-Prüfungen) sorgen dafür, dass
   ein erneuter Lauf keine Fehler erzeugt. Ein zweiter Migrationslauf auf bereits
   migrierter CI-Datenbank ist Bestandteil der laufenden Wartungstests.

Vor jedem Release mit Schemaänderungen: Migration lokal gegen einen Dump der Produktion testen
(siehe [backup-restore.md](backup-restore.md)).

## Wartung der Datenbank über SSH

```bash
# Verbindungstest
cd ~/hms && APP_ENV=prod php bin/console dbal:run-sql "SELECT 1"

# Schema-Konsistenz pruefen
APP_ENV=prod php bin/console doctrine:schema:validate --skip-sync

# Backup (auch automatisch bei jedem Deployment)
APP_ENV=prod php bin/console app:db-backup --keep=14
```

## IONOS-Besonderheiten

- IONOS MariaDB-Versionen (z. B. 10.4, 10.5, 10.6) unterscheiden sich in Details von MySQL 8;
  die CI testet gegen MySQL 8.0, Doctrine wertet `serverVersion=mariadb-X.Y.Z` und setzt
  MariaDB-Verhalten (z. B. `utf8mb4`-Defaults, keine funktionale Index-Prüfung) korrekt.
- Verbindungslimits des Shared-Hostings: die App nutzt Persistenz-Optionen aus DBAL-Defaults;
  bei Fehler `too many connections` IONOS-Support kontaktieren.
- Timezone: IONOS-MariaDB nutzt Systemzeit; das Projekt speichert Datumsangaben über Doctrine
  (UTC-konsistent, siehe `config/packages/doctrine.yaml`).
