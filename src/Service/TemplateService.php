<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\MessageTemplate;
use App\Repository\MessageTemplateRepository;
use Psr\Log\LoggerInterface;

/**
 * Verwaltung und Rendering der E-Mail- und Rechnungsvorlagen aus dem Admin-Bereich.
 *
 * Vorlagen enthalten Platzhalter in der Form {{name}}. Fehlt eine Vorlage in der
 * Datenbank, wird die im Code hinterlegte Standardvorlage verwendet.
 */
class TemplateService
{
    public const TYPE_EMAIL = 'email';
    public const TYPE_INVOICE = 'invoice';

    public const KEY_DEPOSIT_REQUEST = 'email_deposit_request';
    public const KEY_DEPOSIT_REMINDER = 'email_deposit_reminder';
    public const KEY_DEPOSIT_CANCELLED = 'email_deposit_cancelled';
    public const KEY_BOOKING_CONFIRMATION = 'email_booking_confirmation';
    public const KEY_INVOICE_DEPOSIT = 'invoice_deposit';
    public const KEY_INVOICE_FINAL = 'invoice_final';

    public const PLACEHOLDERS = [
        '{{guest_name}}',
        '{{room_name}}',
        '{{start_date}}',
        '{{end_date}}',
        '{{nights}}',
        '{{total_price}}',
        '{{deposit_percent}}',
        '{{deposit_amount}}',
        '{{deposit_due_date}}',
        '{{cancel_date}}',
        '{{final_amount}}',
        '{{invoice_number}}',
        '{{booking_reference}}',
        '{{bank_details}}',
    ];

    private const DEFAULTS = [
        self::KEY_DEPOSIT_REQUEST => [
            'name' => 'E-Mail: Anzahlung anfordern',
            'type' => self::TYPE_EMAIL,
            'subject' => 'Ihre Buchung bei Altstadtferienwohnung Stralsund – Anzahlung erforderlich',
            'body' => "<p>Hallo {{guest_name}},</p><p>vielen Dank für Ihre Buchung von <strong>{{room_name}}</strong> vom {{start_date}} bis {{end_date}} (Gesamtpreis: {{total_price}} €).</p><p>Um die Reservierung verbindlich zu machen, bitten wir Sie um eine Anzahlung in Höhe von <strong>{{deposit_percent}}% des Gesamtpreises, also {{deposit_amount}} €</strong> bis zum <strong>{{deposit_due_date}}</strong> per Überweisung:</p><p>{{bank_details}}</p><p>Als Verwendungszweck geben Sie bitte unsere Buchungsreferenz <strong>{{booking_reference}}</strong> an.</p><p>Sie erhalten eine Bestätigung, sobald die Zahlung bei uns eingegangen ist. Ohne Eingang der Anzahlung bis zum genannten Datum behalten wir uns eine Stornierung der Reservierung vor.</p><p>Mit freundlichen Grüßen<br>Altstadtferienwohnung Stralsund</p>",
            'description' => 'Wird automatisch nach einer neuen Buchung mit Anzahlungspflicht versendet.',
        ],
        self::KEY_DEPOSIT_REMINDER => [
            'name' => 'E-Mail: Zahlungserinnerung mit Löschfrist',
            'type' => self::TYPE_EMAIL,
            'subject' => 'Erinnerung: Anzahlung für Ihre Buchung {{booking_reference}} noch offen',
            'body' => "<p>Hallo {{guest_name}},</p><p>leider haben wir die Anzahlung in Höhe von <strong>{{deposit_amount}} €</strong> für Ihre Buchung von <strong>{{room_name}}</strong> ({{start_date}} bis {{end_date}}, Referenz {{booking_reference}}) noch nicht erhalten.</p><p>Bitte überweisen Sie den Betrag bis zum <strong>{{cancel_date}}</strong>:</p><p>{{bank_details}}</p><p><strong>Wichtig:</strong> Sollte die Anzahlung nicht bis zum {{cancel_date}} eingehen, wird die Reservierung automatisch storniert und der Zeitraum wieder freigegeben.</p><p>Mit freundlichen Grüßen<br>Altstadtferienwohnung Stralsund</p>",
            'description' => 'Wird versendet, wenn die Zahlungsfrist abgelaufen ist (täglich via app:process-payments).',
        ],
        self::KEY_DEPOSIT_CANCELLED => [
            'name' => 'E-Mail: Storno wegen ausgebliebener Anzahlung',
            'type' => self::TYPE_EMAIL,
            'subject' => 'Ihre Buchung {{booking_reference}} wurde storniert',
            'body' => "<p>Hallo {{guest_name}},</p><p>da wir die fällige Anzahlung in Höhe von <strong>{{deposit_amount}} €</strong> nicht bis zum {{cancel_date}} erhalten haben, wurde Ihre Reservierung für <strong>{{room_name}}</strong> ({{start_date}} bis {{end_date}}) leider storniert.</p><p>Sie können gerne eine neue Buchung anfragen, sofern der Zeitraum noch verfügbar ist.</p><p>Mit freundlichen Grüßen<br>Altstadtferienwohnung Stralsund</p>",
            'description' => 'Wird bei automatischer Storno nach Ablauf der Löschfrist versendet.',
        ],
        self::KEY_BOOKING_CONFIRMATION => [
            'name' => 'E-Mail: Buchungsbestätigung',
            'type' => self::TYPE_EMAIL,
            'subject' => 'Ihre Buchungsbestätigung (Referenz {{booking_reference}})',
            'body' => "<p>Hallo {{guest_name}},</p><p>vielen Dank für Ihre Buchung! Wir bestätigen Ihnen Ihre Reservierung:</p><p><strong>{{room_name}}</strong><br>Anreise: {{start_date}}<br>Abreise: {{end_date}} ({{nights}} Nächte)<br>Gesamtpreis: {{total_price}} €</p><p>Ihre Buchungsreferenz lautet <strong>{{booking_reference}}</strong>. Bitte bewahren Sie diese E-Mail für Ihre Unterlagen auf.</p><p>Wir freuen uns auf Ihren Besuch!</p><p>Mit freundlichen Grüßen</p>",
            'description' => 'Wird automatisch nach jeder neuen Web-Buchung ohne Anzahlungspflicht versendet.',
        ],
        self::KEY_INVOICE_DEPOSIT => [
            'name' => 'Rechnung: Anzahlung',
            'type' => self::TYPE_INVOICE,
            'subject' => null,
            'body' => "<p><strong>Rechnung {{invoice_number}}</strong></p><p>Kunde: {{guest_name}}<br>Buchungsreferenz: {{booking_reference}}</p><p>Leistung: Übernachtung {{room_name}}, {{start_date}} bis {{end_date}}</p><p>Anzahlung ({{deposit_percent}}% des Gesamtpreises {{total_price}} €): <strong>{{deposit_amount}} €</strong></p><p>Zahlbar bis {{deposit_due_date}} per Überweisung an:</p><p>{{bank_details}}</p>",
            'description' => 'Rechnungsvorlage für Anzahlung (Export als CSV/Druck im Admin-Bereich).',
        ],
        self::KEY_INVOICE_FINAL => [
            'name' => 'Rechnung: Abschlusszahlung',
            'type' => self::TYPE_INVOICE,
            'subject' => null,
            'body' => "<p><strong>Rechnung {{invoice_number}}</strong></p><p>Kunde: {{guest_name}}<br>Buchungsreferenz: {{booking_reference}}</p><p>Leistung: Übernachtung {{room_name}}, {{start_date}} bis {{end_date}}</p><p>Anzahlung: {{deposit_amount}} €<br>Restbetrag: <strong>{{final_amount}} €</strong></p><p>Gesamtpreis: {{total_price}} €</p><p>Zahlbar per Überweisung an:</p><p>{{bank_details}}</p>",
            'description' => 'Rechnungsvorlage für die Abschlusszahlung (Export als CSV/Druck im Admin-Bereich).',
        ],
    ];

    public function __construct(
        private MessageTemplateRepository $templateRepository,
        private LoggerInterface $logger,
    ) {}

    /**
     * Legt fehlende Standardvorlagen in der Datenbank an (idempotent).
     *
     * @return int Anzahl neu angelegter Vorlagen
     */
    public function ensureDefaults(): int
    {
        $created = 0;
        foreach (self::DEFAULTS as $key => $definition) {
            if ($this->templateRepository->findByKey($key) !== null) {
                continue;
            }
            $template = new MessageTemplate();
            $template->setTemplateKey($key);
            $template->setName($definition['name']);
            $template->setType($definition['type']);
            $template->setSubject($definition['subject']);
            $template->setBody($definition['body']);
            $template->setDescription($definition['description']);
            $this->templateRepository->save($template);
            $created++;
        }

        return $created;
    }

    /**
     * @return array<string, array{name: string, type: string, subject: ?string, body: string, description: ?string, placeholders: string[], editable: bool}>
     */
    public function defaults(): array
    {
        $result = [];
        foreach (self::DEFAULTS as $key => $definition) {
            $result[$key] = [
                'name' => $definition['name'],
                'type' => $definition['type'],
                'subject' => $definition['subject'],
                'body' => $definition['body'],
                'description' => $definition['description'],
                'placeholders' => self::PLACEHOLDERS,
                'editable' => true,
            ];
        }

        return $result;
    }

    /**
     * Liefert die wirksame Vorlage (DB-Eintrag oder Standard).
     */
    public function getTemplate(string $key): MessageTemplate
    {
        $template = $this->templateRepository->findByKey($key);
        if ($template !== null) {
            return $template;
        }

        $definition = self::DEFAULTS[$key] ?? null;
        if ($definition === null) {
            throw new \InvalidArgumentException(sprintf('Unbekannte Vorlage: %s', $key));
        }

        $template = new MessageTemplate();
        $template->setTemplateKey($key);
        $template->setName($definition['name']);
        $template->setType($definition['type']);
        $template->setSubject($definition['subject']);
        $template->setBody($definition['body']);

        return $template;
    }

    public function isKnownKey(string $key): bool
    {
        return isset(self::DEFAULTS[$key]);
    }

    /**
     * Speichert eine gepflegte Vorlage (anlegen oder aktualisieren).
     */
    public function saveTemplate(MessageTemplate $template): void
    {
        $this->templateRepository->save($template);
    }

    /**
     * Ersetzt alle Platzhalter in Betreff und Text. Unbekannte Platzhalter
     * werden aus dem Ergebnis entfernt.
     *
     * @param array<string, string|int|float|null> $values
     * @return array{subject: ?string, body: string}
     */
    public function render(string $key, array $values): array
    {
        $template = $this->getTemplate($key);

        return [
            'subject' => $this->replacePlaceholders($template->getSubject(), $values),
            'body' => $this->replacePlaceholders($template->getBody(), $values),
        ];
    }

    /**
     * @param array<string, string|int|float|null> $values
     */
    private function replacePlaceholders(?string $text, array $values): ?string
    {
        if ($text === null) {
            return null;
        }

        return preg_replace_callback('/{{[a-z_]+}}/', function (array $match) use ($values): string {
            $placeholder = $match[0];
            $name = substr($placeholder, 2, -2);
            if (!\array_key_exists($name, $values)) {
                $this->logger->warning('Unbekannter Platzhalter in Vorlage', ['placeholder' => $name]);

                return '';
            }

            return (string) $values[$name];
        }, $text) ?? $text;
    }
}
