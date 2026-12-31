# Backup & Restore (IONOS)

## Was gesichert wird

| Objekt | Methode | Ort |
|---|---|---|
| Datenbank | `php bin/console app:db-backup` (mysqldump, gzip) | `~/hms/var/backups/db-<Zeitstempel>.sql.gz` |
| Upload-Verzeichnis | SFTP-Download von `~/hms/public/uploads/` | Lokal / externer Speicher |
| Produktionskonfiguration `.env.local` | SFTP-Download (chmod 600) | Lokaler Tresor des Betreibers |
| JWT-Schlüssel `config/jwt/` | SFTP-Download | Lokaler Tresor des Betreibers |

Backups liegen unter `var/backups/` – **außerhalb** von `public/`, damit sie nicht öffentlich
abrufbar sind; Dateirechte `0600`. Die Aufbewahrung regelt `--keep=<N>` (Deployment-Standard: 14).

## Automatisches Backup

Bei **jedem Deployment** läuft vor der Migration:

```bash
cd $IONOS_PROJECT_ROOT && APP_ENV=prod php bin/console app:db-backup --keep=14
```

Schlägt das Backup fehl, bricht das Deployment **vor** der Migration ab – es wird nie ohne
Sicherung migriert.

## Manuelles Backup (SSH)

```bash
cd ~/hms
APP_ENV=prod php bin/console app:db-backup --keep=14
```

Alternativ mit Bordmitteln von IONOS (phpMyAdmin → Export, gzip) – gleicher Ablageort beachten.

## Upload-Verzeichnis separat sichern

```bash
# Lokal ausführen (Beispiel)
sftp -P <PORT> <BENUTZER>@<SSH_HOST>
sftp> get -r /homepages/<kd>/<id>/htdocs/hms/public/uploads ./uploads-backup-$(date +%F)
```

Empfehlung: wöchentlich und vor jedem Deployment.

## Wiederherstellung (Restore)

### Datenbank

```bash
# 1. Backup vom Server holen (falls lokal nicht vorhanden)
scp -P <PORT> <BENUTZER>@<SSH_HOST>:/homepages/<kd>/<id>/htdocs/hms/var/backups/db-<Zeitstempel>.sql.gz .

# 2. Entpacken
gunzip db-<Zeitstempel>.sql.gz

# 3. Import über IONOS (phpMyAdmin → Import) ODER per mysql-Client (IONOS db host erlaubt externen Zugriff):
mysql -h <DB_HOST> -u <DB_USER> -p <DB_NAME> < db-<Zeitstempel>.sql
```

### Nach einem fehlgeschlagenen Deployment

1. **Status prüfen**: `var/deployments.log` zeigt den letzten erfolgreichen Commit.
2. **Wurde migriert?** `php bin/console doctrine:migrations:status`
   - Nein → nichts zu tun; der nächste Deployment-Versuch startet von vorne.
   - Ja, und die Migration ist kritisch fehlgeschlagen → Datenbank aus dem Backup
     wiederherstellen (oben), danach den **vorherigen** Commit deployen:
     ```bash
     git revert <fehlerhafter Commit>   # lokal, pushen -> CI -> Deployment
     ```
3. **Keine unkontrollierten Löschungen**: Fehlt ein Schritt vor dem SFTP-Upload, wurde nichts
   verändert; schlägt der Upload selbst ab, bleiben `.env.local`, `config/jwt/`, `var/` und
   `public/uploads/` unangetastet (per Mirror-Ausschluss).

### Schemaänderungen gesondert behandeln

Migrationen mit `ALTER TABLE` auf großen Tabellen oder Datenumbauten:

1. Vorab lokalen Dump der Produktion in eine Testdatenbank importieren und die Migration dort
   ausführen (siehe [database.md](database.md)).
2. Deployment in einem Wartungsfenster starten (geringe Buchungsaktivität).
3. Nach dem Deployment `doctrine:schema:validate` und Healthcheck prüfen
   (`curl https://<domain>/health`).
4. Das Backup aus Schritt „Datenbankbackup“ mindestens bis zur Abnahme behalten.

### Rollback der Anwendungsversion

Die Anwendung wird aus dem Repository deployed; ein Rollback ist ein Deployment des
vorherigen Commits (`git revert` + Push oder Re-Run eines früheren CI-Laufs). Voraussetzung:
Die Migrationen der nachgezogenen Commits sind rückwärtskompatibel mit dem älteren Code
(nur additive Schemaänderungen, keine gelöschten Spalten ohne Frist).
