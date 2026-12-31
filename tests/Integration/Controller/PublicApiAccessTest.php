<?php
declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\Room;
use App\Service\ICalSyncService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deckt den kompletten Frontend-Buchungsflow ohne Authentifizierung ab:
 * Die Website ruft Rooms, Verfügbarkeit und Buchungen anonym auf.
 */
class PublicApiAccessTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->entityManager = $this->client->getContainer()->get('doctrine')->getManager();

        $schemaTool = new SchemaTool($this->entityManager);
        $metadatas = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadatas);
        $schemaTool->createSchema($metadatas);

        $icalMock = $this->createMock(ICalSyncService::class);
        $icalMock->method('checkAvailability')->willReturn(true);
        static::getContainer()->set(ICalSyncService::class, $icalMock);
    }

    public function testRoomListIsPublicAndExposesFrontendFields(): void
    {
        $this->createTestRoom();

        $this->client->request('GET', '/api/rooms');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);

        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertCount(1, $data['data']);

        $room = $data['data'][0];
        $this->assertSame('Wohnung Hafenblick', $room['name']);
        $this->assertSame('Helle Wohnung mit Loggia', $room['shortDescription']);
        $this->assertSame('Ausführliche Beschreibung', $room['description']);
        $this->assertSame(['62 m²', 'Loggia'], $room['amenities']);
        $this->assertSame(['WLAN', 'Küche'], $room['features']);
        $this->assertSame(['https://example.com/1.jpg'], $room['images']);
        $this->assertSame(62, $room['sizeSqm']);
        $this->assertSame(65.0, (float) $room['cleaningFee']);
        $this->assertSame(100.0, (float) $room['basePrice']);
        $this->assertSame('1. Obergeschoss', $room['floor']);
        $this->assertSame(4, $room['capacity']);
    }

    public function testRoomDetailIsPublic(): void
    {
        $room = $this->createTestRoom();

        $this->client->request('GET', '/api/rooms/' . $room->getId()->toRfc4122());

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);

        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertSame('Wohnung Hafenblick', $data['name']);
        $this->assertSame(65.0, (float) $data['cleaningFee']);
    }

    public function testAvailableRoomsArePublicAndIncludeCleaningFeeInTotalPrice(): void
    {
        $this->createTestRoom();

        $this->client->request('GET', '/api/rooms/available?checkIn=2030-07-01&checkOut=2030-07-05&capacity=2');

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);

        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertTrue($data['success']);
        $this->assertCount(1, $data['rooms']);

        $room = $data['rooms'][0];
        $this->assertSame('100.00', $room['price_per_night']);
        $this->assertSame('65.00', $room['cleaning_fee']);
        $this->assertSame('400.00', $room['stay_price'], '4 Nächte × 100 €');
        $this->assertSame('465.00', $room['total_price'], 'Übernachtung + Endreinigung');
        $this->assertSame(4, $data['search_criteria']['nights']);
    }

    public function testBookingCanBeCreatedAndLookedUpPublicly(): void
    {
        $room = $this->createTestRoom();

        $this->client->request('POST', '/api/bookings', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2030-08-01',
            'end_date' => '2030-08-06',
            'guest_name' => 'Anna Bergmann',
            'guest_email' => 'anna@example.com',
            'guest_phone' => '+49123456789',
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertTrue($data['success']);
        $this->assertNotEmpty($data['booking_hash']);
        $this->assertEquals(565.0, $data['total_price'], '5 Nächte × 100 € + 65 € Endreinigung');

        $this->client->request('GET', '/api/bookings/' . $data['booking_hash']);

        $this->assertResponseStatusCodeSame(Response::HTTP_OK);

        $booking = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertTrue($booking['success']);
        $this->assertSame('anna@example.com', $booking['booking']['guestEmail']);
    }

    public function testProtectedEndpointsStillRequireAuthentication(): void
    {
        $this->client->request('POST', '/api/categories', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode(['name' => 'Nicht erlaubt']));

        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    protected function tearDown(): void
    {
        $this->entityManager->clear();
        self::ensureKernelShutdown();
        parent::tearDown();
    }

    private function createTestRoom(): Room
    {
        $room = new Room();
        $room->setName('Wohnung Hafenblick');
        $room->setSlug('wohnung-hafenblick-' . uniqid());
        $room->setCapacity(4);
        $room->setBasePrice('100.00');
        $room->setCleaningFee('65.00');
        $room->setShortDescription('Helle Wohnung mit Loggia');
        $room->setDescription('Ausführliche Beschreibung');
        $room->setAmenities(['62 m²', 'Loggia']);
        $room->setFeatures(['WLAN', 'Küche']);
        $room->setImages(['https://example.com/1.jpg']);
        $room->setSizeSqm(62);
        $room->setFloor('1. Obergeschoss');
        $room->setIsActive(true);

        $this->entityManager->persist($room);
        $this->entityManager->flush();

        return $room;
    }
}
