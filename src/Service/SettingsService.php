<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\Setting;
use App\Repository\SettingRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Liefert und pflegt betriebliche Einstellungen aus dem Admin-Bereich.
 *
 * Fallback-Reihenfolge: DB-Wert -> Env-Wert -> Code-Default.
 * Nur whitelisted Keys sind pflegbar; unbekannte Keys werden abgewiesen.
 */
class SettingsService
{
    public const KEY_ICAL_FETCH_TIMEOUT = 'ICAL_FETCH_TIMEOUT';
    public const KEY_ICAL_CACHE_TTL = 'ICAL_CACHE_TTL';
    public const KEY_BOOKING_FAIL_STRATEGY = 'BOOKING_FAIL_STRATEGY';
    public const KEY_MAX_FILE_SIZE = 'MAX_FILE_SIZE';

    public const KEY_PAYMENT_DEPOSIT_ENABLED = 'PAYMENT_DEPOSIT_ENABLED';
    public const KEY_PAYMENT_DEPOSIT_PERCENT = 'PAYMENT_DEPOSIT_PERCENT';
    public const KEY_PAYMENT_DEADLINE_DAYS = 'PAYMENT_DEADLINE_DAYS';
    public const KEY_PAYMENT_GRACE_DAYS = 'PAYMENT_GRACE_DAYS';
    public const KEY_PAYMENT_EXCLUDE_MANUAL = 'PAYMENT_EXCLUDE_MANUAL';
    public const KEY_PAYMENT_BANK_DETAILS = 'PAYMENT_BANK_DETAILS';

    public const KEY_CANCELLATION_POLICY = 'CANCELLATION_POLICY';

    private const WHITELIST = [
        self::KEY_ICAL_FETCH_TIMEOUT => [
            'type' => 'int',
            'default' => 5,
            'env' => 'ICAL_FETCH_TIMEOUT',
            'min' => 1,
            'max' => 60,
            'description' => 'Timeout in Sekunden für das Abrufen externer iCal-Feeds.',
        ],
        self::KEY_BOOKING_FAIL_STRATEGY => [
            'type' => 'choice',
            'default' => 'closed',
            'env' => 'BOOKING_FAIL_STRATEGY',
            'choices' => ['closed', 'open'],
            'description' => 'Verhalten bei iCal-Fehlern während der Buchung: "closed" lehnt Buchungen ab, "open" lässt sie mit Log zu.',
        ],
        self::KEY_ICAL_CACHE_TTL => [
            'type' => 'int',
            'default' => 300,
            'env' => 'ICAL_CACHE_TTL',
            'min' => 0,
            'max' => 86400,
            'description' => 'Cache-Dauer in Sekunden für externe iCal-Feeds bei Echtzeit-Verfügbarkeits- und Buchungsprüfungen (0 = kein Caching).',
        ],
        self::KEY_MAX_FILE_SIZE => [
            'type' => 'int',
            'default' => 5242880,
            'env' => 'MAX_FILE_SIZE',
            'min' => 1,
            'max' => 52428800,
            'description' => 'Maximale Upload-Dateigröße in Bytes.',
        ],
        self::KEY_PAYMENT_DEPOSIT_ENABLED => [
            'type' => 'choice',
            'default' => 'off',
            'env' => 'PAYMENT_DEPOSIT_ENABLED',
            'choices' => ['on', 'off'],
            'description' => 'Teilzahlung per Überweisung (Anzahlung) aktivieren. Neue Web-Buchungen stehen dann auf "wartet auf Zahlung".',
        ],
        self::KEY_PAYMENT_DEPOSIT_PERCENT => [
            'type' => 'int',
            'default' => 30,
            'env' => 'PAYMENT_DEPOSIT_PERCENT',
            'min' => 1,
            'max' => 100,
            'description' => 'Anzahlung als Prozentanteil vom Gesamtpreis der Buchung.',
        ],
        self::KEY_PAYMENT_DEADLINE_DAYS => [
            'type' => 'int',
            'default' => 7,
            'env' => 'PAYMENT_DEADLINE_DAYS',
            'min' => 1,
            'max' => 60,
            'description' => 'Frist in Tagen nach Buchungseingang, bis zu der die Anzahlung überwiesen werden muss.',
        ],
        self::KEY_PAYMENT_GRACE_DAYS => [
            'type' => 'int',
            'default' => 3,
            'env' => 'PAYMENT_GRACE_DAYS',
            'min' => 1,
            'max' => 30,
            'description' => 'Löschfrist in Tagen nach der Zahlungserinnerung, bevor die Buchung automatisch storniert wird.',
        ],
        self::KEY_PAYMENT_EXCLUDE_MANUAL => [
            'type' => 'choice',
            'default' => 'on',
            'env' => 'PAYMENT_EXCLUDE_MANUAL',
            'choices' => ['on', 'off'],
            'description' => 'Manuell angelegte Buchungen von der Anzahlungspflicht ausnehmen (on) oder ebenfalls mit Anzahlung versehen (off).',
        ],
        self::KEY_PAYMENT_BANK_DETAILS => [
            'type' => 'text',
            'default' => '',
            'env' => 'PAYMENT_BANK_DETAILS',
            'max' => 2000,
            'description' => 'Bankverbindung für Überweisungen (Kontoinhaber, IBAN, BIC, Verwendungszweck-Hinweis). Wird in E-Mail- und Rechnungsvorlagen eingesetzt.',
        ],
        self::KEY_CANCELLATION_POLICY => [
            'type' => 'text',
            'default' => '[{"daysBefore":30,"percent":30},{"daysBefore":14,"percent":50},{"daysBefore":7,"percent":80},{"daysBefore":0,"percent":100}]',
            'env' => 'CANCELLATION_POLICY',
            'max' => 500,
            'description' => 'Storno-Staffel als JSON-Liste: [{"daysBefore":X,"percent":Y}] – ab X Tagen vor Anreise fällt Y Prozent des Reisepreises an; früher ist die Stornierung kostenlos. Aufsteigend nach daysBefore sortiert, daysBefore: 0 bedeutet jederzeit.',
        ],
    ];

    public function __construct(
        private SettingRepository $settingRepository,
        private EntityManagerInterface $entityManager,
        private AuditLoggerService $auditLogger,
    ) {}

    public function isWhitelisted(string $key): bool
    {
        return isset(self::WHITELIST[$key]);
    }

    /**
     * @return array<string, array{key: string, value: mixed, default: mixed, type: string, description: string, choices?: string[], min?: int, max?: int}>
     */
    public function all(): array
    {
        $result = [];
        foreach (array_keys(self::WHITELIST) as $key) {
            $result[$key] = $this->describe($key);
        }

        return $result;
    }

    /**
     * @return array{key: string, value: mixed, default: mixed, type: string, description: string, choices?: string[], min?: int, max?: int}
     */
    public function describe(string $key): array
    {
        $definition = self::WHITELIST[$key];
        $entry = [
            'key' => $key,
            'value' => $this->get($key),
            'default' => $this->getEnvOrDefault($key),
            'type' => $definition['type'],
            'description' => $definition['description'],
        ];
        foreach (['choices', 'min', 'max'] as $extra) {
            if (isset($definition[$extra])) {
                $entry[$extra] = $definition[$extra];
            }
        }

        return $entry;
    }

    /**
     * Wirksamer Wert: DB überschreibt Env/Default.
     */
    public function get(string $key): mixed
    {
        if (!isset(self::WHITELIST[$key])) {
            throw new \InvalidArgumentException(sprintf('Unbekannter Setting-Key: %s', $key));
        }

        $setting = $this->settingRepository->find($key);
        if ($setting === null || $setting->getSettingValue() === null) {
            return $this->getEnvOrDefault($key);
        }

        return $this->cast($key, $setting->getSettingValue());
    }

    public function getBookingFailStrategy(): string
    {
        return (string) $this->get(self::KEY_BOOKING_FAIL_STRATEGY);
    }

    public function isDepositPaymentEnabled(): bool
    {
        return $this->get(self::KEY_PAYMENT_DEPOSIT_ENABLED) === 'on';
    }

    public function getDepositPercent(): int
    {
        return (int) $this->get(self::KEY_PAYMENT_DEPOSIT_PERCENT);
    }

    public function getDepositDeadlineDays(): int
    {
        return (int) $this->get(self::KEY_PAYMENT_DEADLINE_DAYS);
    }

    public function getDepositGraceDays(): int
    {
        return (int) $this->get(self::KEY_PAYMENT_GRACE_DAYS);
    }

    public function isManualBookingExcluded(): bool
    {
        return $this->get(self::KEY_PAYMENT_EXCLUDE_MANUAL) === 'on';
    }

    public function getBankDetails(): string
    {
        return (string) $this->get(self::KEY_PAYMENT_BANK_DETAILS);
    }

    public function getIcalFetchTimeout(): int
    {
        return (int) $this->get(self::KEY_ICAL_FETCH_TIMEOUT);
    }

    public function getIcalCacheTtl(): int
    {
        return (int) $this->get(self::KEY_ICAL_CACHE_TTL);
    }

    /**
     * @return array<string,string> Liste von Feldfehlern (key => Nachricht)
     */
    public function set(string $key, mixed $value): array
    {
        if (!isset(self::WHITELIST[$key])) {
            return [$key => sprintf('Unbekannter Setting-Key: %s', $key)];
        }

        $definition = self::WHITELIST[$key];
        $stringValue = $value === null ? '' : (string) $value;

        if ($definition['type'] === 'int') {
            if (!ctype_digit(ltrim($stringValue, '-')) && $stringValue !== '') {
                return [$key => 'Wert muss eine ganze Zahl sein.'];
            }
            $intValue = (int) $stringValue;
            if ($intValue < $definition['min'] || $intValue > $definition['max']) {
                return [$key => sprintf('Wert muss zwischen %d und %d liegen.', $definition['min'], $definition['max'])];
            }
        } elseif ($definition['type'] === 'choice') {
            if (!\in_array($stringValue, $definition['choices'], true)) {
                return [$key => sprintf('Erlaubte Werte: %s', implode(', ', $definition['choices']))];
            }
        } elseif ($definition['type'] === 'text') {
            if (mb_strlen($stringValue) > $definition['max']) {
                return [$key => sprintf('Wert darf maximal %d Zeichen lang sein.', $definition['max'])];
            }
        }

        $setting = $this->settingRepository->find($key) ?? (new Setting())->setSettingKey($key);
        $setting->setSettingValue($stringValue === '' ? null : $stringValue);
        $setting->setUpdatedAt(new \DateTime());
        $this->entityManager->persist($setting);
        $this->entityManager->flush();

        $this->auditLogger->logSecurityEvent('SETTING_UPDATED', [
            'key' => $key,
            'value' => $stringValue,
        ]);

        return [];
    }

    private function getEnvOrDefault(string $key): mixed
    {
        $definition = self::WHITELIST[$key];
        $envName = $definition['env'];
        $envValue = $_ENV[$envName] ?? $_SERVER[$envName] ?? null;
        $raw = $envValue !== null && trim((string) $envValue) !== '' ? trim((string) $envValue) : (string) $definition['default'];

        return $this->cast($key, $raw);
    }

    private function cast(string $key, mixed $value): mixed
    {
        return self::WHITELIST[$key]['type'] === 'int' ? (int) $value : (string) $value;
    }
}
