<?php
declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class AdminHelpPageTest extends WebTestCase
{
    public function testHelpPageRendersAllSectionsAndTourSteps(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin/hilfe');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $content = $client->getResponse()->getContent();

        foreach ([
            'Buchungskalender',
            'Manuelle Buchung / Blockierung',
            'Buchungen',
            'Rechnungen &amp; Zahlungen',
            'E-Mail- &amp; Rechnungsvorlagen',
            'Ferienwohnungen',
            'Saisonzeiten',
            'Admin-Einladungen',
            'Betriebseinstellungen',
        ] as $section) {
            $this->assertStringContainsString($section, $content);
        }

        $this->assertSame(9, substr_count($content, 'data-controller="help-tour"'));
        $this->assertGreaterThan(40, substr_count($content, 'data-help-tour-step'));
        $this->assertStringContainsString('data-help-tour-target-selector="#hilfe-mb-status"', $content);
        $this->assertStringContainsString('data-controller="help-tts-toggle"', $content);

        // Kalender-Demo bildet den echten Admin-Kalender nach und reagiert auf Tour-Aktionen
        $this->assertStringContainsString('data-controller="help-calendar-demo"', $content);
        $this->assertSame(1, substr_count($content, 'data-controller="help-calendar-demo"'));
        $this->assertStringContainsString('data-help-tour-demo="calendar-view-week"', $content);
        $this->assertStringContainsString('data-help-tour-demo="calendar-view-month"', $content);
        $this->assertStringContainsString('data-help-tour-demo="calendar-open-detail"', $content);

        // Betriebseinstellungen zeigen alle pflegbaren Keys als Zeilen
        foreach ([
            'hilfe-settings-deposit-enabled',
            'hilfe-settings-deposit"',
            'hilfe-settings-deadline',
            'hilfe-settings-grace',
            'hilfe-settings-exclude-manual',
            'hilfe-settings-bank',
            'hilfe-settings-cancellation',
            'hilfe-settings-save',
        ] as $settingsId) {
            $this->assertStringContainsString($settingsId, $content);
        }

        $csp = $client->getResponse()->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self' 'unsafe-inline';", $csp);
        $this->assertStringContainsString('https://fonts.googleapis.com', $csp);
    }

    public function testAdminDashboardLinksToHelpPage(): void
    {
        $client = static::createClient();
        $client->request('GET', '/admin');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $content = $client->getResponse()->getContent();
        $this->assertStringContainsString('/admin/hilfe', $content);
        $this->assertStringContainsString('>Hilfe</a>', $content);
    }
}
