<?php
declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class SimpleTest extends WebTestCase
{
    public function testHomeRendersBookingWebsite(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $content = $client->getResponse()->getContent();
        $this->assertStringContainsString('Hansestadt Stralsund FeWo', $content);
        $this->assertStringContainsString('id="booking-apartment"', $content);
        $this->assertStringContainsString('id="check-form"', $content);
        $this->assertStringContainsString('styles/tailwind-', $content);
        $this->assertStringNotContainsString('cdn.tailwindcss.com', $content);

        // Ohne diese CSP würde der Browser das Inline-JS der Buchungslogik blockieren
        $csp = $client->getResponse()->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self' 'unsafe-inline';", $csp);
        $this->assertStringNotContainsString('cdn.tailwindcss.com', $csp);
    }

    public function testHealthCheck(): void
    {
        $client = static::createClient();
        $client->request('GET', '/health');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);
        $this->assertStringContainsString('healthy', $client->getResponse()->getContent());
    }
}