<?php
declare(strict_types=1);

namespace App\Tests\Controller;

use Sabre\VObject\Reader;

class ICalExportTest extends AdminApiTestCase
{
    public function testExportFeedReturnsValidICalWithBookings(): void
    {
        $room = $this->createRoom('Feed Wohnung', 'feed-wohnung');
        $d = static fn (string $modifier): string => (new \DateTimeImmutable('today'))->modify($modifier)->format('Y-m-d');
        $this->createBooking($room, $d('+90 days'), $d('+95 days'), 'confirmed');
        $this->createBooking($room, $d('+180 days'), $d('+185 days'), 'blocked');
        $this->createBooking($room, $d('+270 days'), $d('+274 days'), 'cancelled');

        $this->client->request('GET', "/ical/feed-wohnung/{$room->getIcalExportToken()}.ics");
        $this->assertResponseIsSuccessful();

        $response = $this->client->getResponse();
        $this->assertSame('text/calendar; charset=utf-8', $response->headers->get('Content-Type'));

        $content = $response->getContent();
        $this->assertStringNotContainsString('Testgast', $content);
        $this->assertStringNotContainsString('gast@example.com', $content);

        $calendar = Reader::read($content);
        $events = $calendar->select('VEVENT');
        $this->assertCount(3, $events);

        $statuses = [];
        $summaries = [];
        foreach ($events as $event) {
            $statuses[] = (string) $event->STATUS;
            $summaries[] = (string) $event->SUMMARY;
        }
        sort($statuses);
        $this->assertSame(['CANCELLED', 'CONFIRMED', 'CONFIRMED'], $statuses);
        $this->assertContains('Blockiert', $summaries);
        $this->assertContains('Reserved', $summaries);
    }

    public function testExportFeedRequiresValidToken(): void
    {
        $room = $this->createRoom('Feed Wohnung', 'feed-wohnung');

        $this->client->request('GET', '/ical/feed-wohnung/' . str_repeat('0', 32) . '.ics');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testExportFeedRequiresExistingSlug(): void
    {
        $room = $this->createRoom('Feed Wohnung', 'feed-wohnung');

        $this->client->request('GET', "/ical/gibt-es-nicht/{$room->getIcalExportToken()}.ics");
        $this->assertResponseStatusCodeSame(404);
    }

    public function testExportFeedHiddenForInactiveRooms(): void
    {
        $room = $this->createRoom('Inaktive Wohnung', 'inaktive-wohnung', false);

        $this->client->request('GET', "/ical/inaktive-wohnung/{$room->getIcalExportToken()}.ics");
        $this->assertResponseStatusCodeSame(404);
    }

    public function testAdminRoomSerializationContainsExportUrl(): void
    {
        $this->loginAdmin();
        $this->createRoom('Feed Wohnung', 'feed-wohnung');

        $this->client->request('GET', '/api/admin/rooms');
        $this->assertResponseIsSuccessful();

        $rooms = $this->responseData()['data'];
        $this->assertCount(1, $rooms);
        $this->assertMatchesRegularExpression('#^http://.+/ical/feed-wohnung/[0-9a-f]{32}\.ics$#', $rooms[0]['ical_export']['url']);
    }

    public function testAdminCanRotateExportToken(): void
    {
        $this->loginAdmin();
        $room = $this->createRoom('Feed Wohnung', 'feed-wohnung');
        $oldToken = $room->getIcalExportToken();

        $this->requestJson('POST', "/api/admin/rooms/{$room->getId()?->toRfc4122()}/ical-token", []);
        $this->assertResponseIsSuccessful();

        $data = $this->responseData();
        $this->assertTrue($data['success']);

        /** @var \App\Entity\Room $room */
        $em = $this->client->getContainer()->get('doctrine')->getManager();
        $room = $em->find(\App\Entity\Room::class, $room->getId());
        $this->assertNotSame($oldToken, $room->getIcalExportToken());

        // Alte URL ist ungültig, neue funktioniert
        $this->client->request('GET', "/ical/feed-wohnung/{$oldToken}.ics");
        $this->assertResponseStatusCodeSame(404);

        $this->client->request('GET', "/ical/feed-wohnung/{$room->getIcalExportToken()}.ics");
        $this->assertResponseIsSuccessful();
    }
}
