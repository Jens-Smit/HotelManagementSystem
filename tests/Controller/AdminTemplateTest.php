<?php
declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Component\HttpFoundation\Response;

/**
 * Admin-API für die E-Mail- und Rechnungsvorlagen (rutschfester Editor im Dashboard).
 */
class AdminTemplateTest extends AdminApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAdmin();
    }

    public function testListContainsAllTemplatesWithPlaceholders(): void
    {
        $this->client->request('GET', '/api/admin/templates');
        $this->assertResponseIsSuccessful();

        $data = $this->responseData()['data'];
        $keys = array_column($data, 'key');
        $this->assertSame([
            'email_deposit_request',
            'email_deposit_reminder',
            'email_deposit_cancelled',
            'email_booking_confirmation',
            'invoice_deposit',
            'invoice_final',
        ], $keys);

        foreach ($data as $template) {
            $this->assertNotSame('', $template['body']);
            $this->assertContains('{{guest_name}}', $template['placeholders']);
        }

        // Anzahlungs-/Rechnungsvorlagen referenzieren die Anzahlungssumme
        $depositTemplates = array_values(array_filter($data, fn ($t) => $t['key'] !== 'email_booking_confirmation'));
        foreach ($depositTemplates as $template) {
            $this->assertStringContainsString('{{deposit_amount}}', $template['body']);
        }

        // E-Mail-Vorlagen haben einen Betreff, Rechnungen nicht
        $emails = array_values(array_filter($data, fn ($t) => $t['type'] === 'email'));
        $invoices = array_values(array_filter($data, fn ($t) => $t['type'] === 'invoice'));
        $this->assertCount(4, $emails);
        $this->assertCount(2, $invoices);
        foreach ($invoices as $invoice) {
            $this->assertNull($invoice['subject']);
        }
    }

    public function testUpdatePersistsSubjectAndBody(): void
    {
        $this->requestJson('PUT', '/api/admin/templates/email_deposit_request', [
            'subject' => 'Neue Betreffzeile für {{guest_name}}',
            'body' => '<p>Neuer Anzahlungstext: {{deposit_amount}} € bis {{deposit_due_date}}.</p>',
        ]);
        $this->assertResponseIsSuccessful();
        $this->assertTrue($this->responseData()['success']);

        $this->client->request('GET', '/api/admin/templates');
        $template = null;
        foreach ($this->responseData()['data'] as $t) {
            if ($t['key'] === 'email_deposit_request') {
                $template = $t;
            }
        }
        $this->assertNotNull($template);
        $this->assertSame('Neue Betreffzeile für {{guest_name}}', $template['subject']);
        $this->assertSame('<p>Neuer Anzahlungstext: {{deposit_amount}} € bis {{deposit_due_date}}.</p>', $template['body']);
    }

    public function testUpdateRejectsEmptyBody(): void
    {
        $this->requestJson('PUT', '/api/admin/templates/email_deposit_reminder', ['subject' => 'Betreff', 'body' => '']);
        $this->assertSame(Response::HTTP_BAD_REQUEST, $this->client->getResponse()->getStatusCode());
        $this->assertSame('VALIDATION_ERROR', $this->responseData()['error']);
    }

    public function testUpdateRejectsEmailWithoutSubject(): void
    {
        $this->requestJson('PUT', '/api/admin/templates/email_deposit_cancelled', ['subject' => '', 'body' => '<p>Text</p>']);
        $this->assertSame(Response::HTTP_BAD_REQUEST, $this->client->getResponse()->getStatusCode());
        $this->assertStringContainsString('Betreff', $this->responseData()['message']);
    }

    public function testUpdateRejectsUnknownKey(): void
    {
        $this->requestJson('PUT', '/api/admin/templates/does_not_exist', ['body' => '<p>Text</p>']);
        $this->assertSame(Response::HTTP_NOT_FOUND, $this->client->getResponse()->getStatusCode());
        $this->assertSame('UNKNOWN_TEMPLATE', $this->responseData()['error']);
    }
}
