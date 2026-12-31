<?php
declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Anreise-Sektion: OpenStreetMap-Kartenausschnitt statt externer
 * Karten-Links, Partner- und Entwickler-Karten mit Logos.
 */
class WebsiteAnfahrtTest extends WebTestCase
{
    public function testAnfahrtShowsOsmMapInsteadOfMapLinks(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        $this->assertResponseIsSuccessful();

        $iframe = $crawler->filter('section#anfahrt figure iframe');
        $this->assertCount(1, $iframe, 'Die Anreise-Sektion enthält genau einen OSM-Karten-iframe');
        $this->assertStringContainsString('openstreetmap.org/export/embed.html', $iframe->attr('src'));
        $this->assertStringContainsString('marker=54.3123185', $iframe->attr('src'), 'Der Marker zeigt auf die Badstüber Straße 11a');
        $this->assertSame('lazy', $iframe->attr('loading'));

        $html = $client->getResponse()->getContent();
        $this->assertStringNotContainsString('google.com/maps', $html, 'Keine Google-Maps-Links mehr auf der Startseite');
        $this->assertStringNotContainsString('openstreetmap.org/search', $html, 'Keine OSM-Routenplan-Links mehr auf der Startseite');
    }

    public function testPartnerSectionLinksPartnerAndDeveloper(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        $this->assertResponseIsSuccessful();

        $partnerLinks = $crawler->filter('section#anfahrt a[href^="https://"]')->extract(['href']);
        $this->assertContains('https://your-trip.eu/', $partnerLinks);
        $this->assertContains('https://visiongastro.de/', $partnerLinks);
        $this->assertContains('https://jenssmit.de/', $partnerLinks);

        $this->assertCount(1, $crawler->filter('img[src*="images/partners/your-trip.svg"]'));
        $this->assertCount(1, $crawler->filter('img[src*="images/partners/visiongastro.png"]'));
        $this->assertCount(1, $crawler->filter('img[src*="images/partners/jenssmit.svg"]'));
    }
}
