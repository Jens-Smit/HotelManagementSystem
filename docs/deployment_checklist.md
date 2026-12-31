# Production Deployment Checklist

## Pre-Deployment

- [ ] All tests passing (`php bin/phpunit`)
- [ ] PHPStan level 6 passing (`vendor/bin/phpstan analyse`; läuft zusätzlich in der CI)
- [ ] E2E-Tests grün (`php bin/phpunit -c phpunit.e2e.xml`)
- [ ] `.env` properly configured (not `.env.local`)
- [ ] APP_ENV=prod in `.env`
- [ ] APP_DEBUG=0 in `.env`
- [ ] Strong APP_SECRET generated
- [ ] Database credentials secured
- [ ] Mailer configured and tested

## Database

- [ ] Backup existing database
- [ ] Run migrations: `php bin/console doctrine:migrations:migrate --no-interaction`
- [ ] Verify migrations: `php bin/console doctrine:migrations:status`
- [ ] Check database indexes: `SHOW INDEX FROM rooms;`

## Cron Jobs (optional)

Kalender-Abgleich, Anzahlungs-Verarbeitung und Token-Bereinigung laufen automatisch nach HTTP-Requests (gedrosselt: Sync max. alle 15 Min., Zahlungen max. 1×/Std., Token-Bereinigung max. 1×/Tag). Cron-Jobs sind nur bei sehr wenig Traffic nötig:

- [ ] Optional in crontab: `*/15 * * * * cd /var/www/pms && php bin/console app:sync-calendars >> /var/log/pms-sync.log 2>&1`
- [ ] Optional in crontab (täglich, z.B. 03:30 Uhr): `30 3 * * * cd /var/www/pms && php bin/console app:purge-tokens >> /var/log/pms-purge.log 2>&1`
      (löscht abgelaufene Gäste-Magic-Link-Tokens und verbrauchte Admin-Einladungen)
- [ ] Create log directory: `mkdir -p /var/log && touch /var/log/pms-sync.log`
- [ ] Set log permissions: `chmod 664 /var/log/pms-sync.log`
- [ ] Test manual sync: `php bin/console app:sync-calendars`

## Web Server

- [ ] Configure Nginx/Apache for Symfony
- [ ] Enable HTTPS (Let's Encrypt)
- [ ] Configure CORS if needed
- [ ] Set proper file permissions: `chmod -R 755 var/`
- [ ] Clear cache: `php bin/console cache:clear --env=prod`
- [ ] Warm up cache: `php bin/console cache:warmup --env=prod`

## Monitoring

- [ ] Setup error logging (Sentry/Monolog)
- [ ] Configure log rotation for `/var/log/pms-sync.log`
- [ ] Add health check endpoint monitoring
- [ ] Setup alerting for sync failures
- [ ] Monitor database query performance

## Security

- [ ] Review firewall rules
- [ ] Enable rate limiting on API endpoints
- [ ] Verify HTTPS is enforced
- [ ] `SECURE_COOKIES=true` in `.env` gesetzt (Setzt das Secure-Flag auf den
      Auth-Cookies BEARER und refresh_token; Pflicht bei Produktionsbetrieb
      mit HTTPS. Ein über HTTPS eingehender Request setzt das Flag auch ohne
      die Variable)
- [ ] Check for exposed sensitive files (.env, composer.json)
- [ ] Run security checker: `composer audit`
- [ ] Fixtures in Produktion NICHT laden (`doctrine:fixtures:load` nur im Test/Staging – Admin-Zugang `admin@example.com` / `password123` aus Fixtures darf nie in Produktion existieren)

## Post-Deployment

- [ ] Test booking creation via API
- [ ] Verify iCal sync runs successfully
- [ ] Check email notifications
- [ ] Monitor logs for first 24h
- [ ] Test conflict detection
- [ ] Verify optimistic locking works

## SFTP-Deploy via GitHub Actions

Der Workflow in `.github/workflows/tests.yml` deployt nach jedem grünen Push
auf `main` den produktionsbereiten Code (Composer ohne Dev-Pakete,
kompilierte Assets) per SFTP auf den Host – **ohne dass ein Secrets-Wert im
Repository steht**. Ohne hinterlegte Secrets wird der Deploy übersprungen
und nur die Tests ausgeführt.

### Erforderliche GitHub Secrets (Repository → Settings → Secrets and variables → Actions)

| Secret | Inhalt | Beispiel |
|---|---|---|
| `SFTP_HOST` | Hostname des Zielservers | `sftp.example.com` |
| `SFTP_USER` | SFTP-Benutzer | `deploy` |
| `SFTP_PASSWORD` | Passwort des SFTP-Benutzers (Passwort-Auth, kein SSH-Key nötig) | `••••••••` |
| `SFTP_PORT` | SFTP-Port (optional, Default 22) | `22` |
| `SFTP_TARGET` | Absoluter Zielpfad des Projekts auf dem Host | `/var/www/hms` |

Sobald `SFTP_HOST` gesetzt ist, wird bei jedem Push auf `main` automatisch
gespiegelt (`mirror --reverse` mit Ausschlüssen für `.git`, `.github`, `.env*`,
`config/jwt`, `var`, `public/uploads`, `tests`, `website`).

### Einmalige Einrichtung auf dem Host (nicht Teil des Workflows)

Der Deploy spiegelt nur den Code. Folgende Daten liegen außerhalb des
Repositorys und müssen einmalig auf dem Host angelegt werden:

- [ ] Zielverzeichnis anlegen: `mkdir -p /var/www/hms && cd /var/www/hms`
- [ ] `.env` von Hand anlegen (Vorlage: `.env.example`) – mindestens:
      `APP_ENV=prod`, `APP_DEBUG=0`, starker `APP_SECRET`, `DATABASE_URL`,
      `MAILER_DSN`, `CONTACT_FROM_EMAIL`, `CONTACT_FROM_NAME`,
      `JWT_PASSPHRASE`, `BOOKING_FAIL_STRATEGY=closed`, `SECURE_COOKIES=true`
- [ ] `config/jwt/private.pem` und `config/jwt/public.pem` erzeugen:
      `php bin/console lexik:jwt:generate-keypair --overwrite`
      (Passphrase = `JWT_PASSPHRASE` aus der `.env`)
- [ ] Datenbank anlegen und Migrationen ausführen:
      `php bin/console doctrine:database:create` und
      `php bin/console doctrine:migrations:migrate --no-interaction`
- [ ] Mail-Vorlagen initialisieren: `php bin/console app:process-payments`
      (legt fehlende Standardvorlagen idempotent an)
- [ ] `public/uploads/` beschreibbar machen (`chown` auf den Web-Server-User)
- [ ] `var/` beschreibbar machen (Cache/Logs), danach
      `php bin/console cache:clear --env=prod && php bin/console cache:warmup --env=prod`
- [ ] Ersten Admin anlegen: Einladung über die Admin-API erzeugen
      (`POST /api/admin/invitations`) bzw. im Notweg über einen bestehenden
      Benutzer mit `php bin/console app:promote-admin <email>`, danach
      Registrierung über `/register` mit dem Einladungslink
- [ ] Cron-Jobs (siehe oben) und Web-Server-vHost (DocumentRoot `public/`)
      konfigurieren

Hinweis: `composer` und PHP ≥ 8.2 müssen auf dem Host verfügbar sein, da
Migrationen und Cache-Warmup dort laufen.

## Rollback Plan

If issues occur:
```bash
# 1. Restore database from backup
mysql pms_db < backup.sql

# 2. Rollback code
git checkout <previous-stable-tag>

# 3. Clear cache
php bin/console cache:clear --env=prod

# 4. Restore cron job if changed
crontab -e