<?php
declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\Room;
use App\Entity\RoomService;
use App\Entity\SeasonPrice;
use App\Entity\Service;
use App\Entity\ServiceSeasonPrice;
use App\Enum\ServicePricingType;
use App\Service\ICalSyncService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class BookingExtrasTest extends WebTestCase
{
    private $client;
    private $entityManager;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();

        /** @var EntityManagerInterface $entityManager */
        $this->entityManager = $this->client->getContainer()->get('doctrine')->getManager();

        $metadata = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool = new SchemaTool($this->entityManager);
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        $icalMock = $this->createMock(ICalSyncService::class);
        $icalMock->method('checkAvailability')->willReturn(true);
        static::getContainer()->set(ICalSyncService::class, $icalMock);
    }

    public function testBookingWithExtraBedsAndServicesCalculatesTotalAndStoresSnapshot(): void
    {
        $room = $this->createRoom();
        $mandatory = $this->createService('Kurtaxe', ServicePricingType::PerPersonPerNight, '2.00', true);
        $breakfast = $this->createService('Frühstück', ServicePricingType::PerPersonPerNight, '12.50', false);
        $this->createService('Massage', ServicePricingType::PerAccommodation, '45.00', false);
        $this->assign($room, $mandatory);
        $this->assign($room, $breakfast);

        $season = new SeasonPrice();
        $season->setRoom($room);
        $season->setName('Hauptsaison');
        $season->setStartDate(new \DateTime('2031-07-01'));
        $season->setEndDate(new \DateTime('2031-08-31'));
        $season->setPricePerNight('150.00');
        $season->setExtraBedPrice('35.00');
        $this->entityManager->persist($season);

        $override = new ServiceSeasonPrice();
        $override->setService($breakfast);
        $override->setSeasonPrice($season);
        $override->setPrice('15.00');
        $this->entityManager->persist($override);
        $this->entityManager->flush();

        $this->client->request('POST', '/api/bookings', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2031-07-01',
            'end_date' => '2031-07-04',
            'guest_name' => 'Max Mustermann',
            'guest_email' => 'max@example.com',
            'guest_count' => 3,
            'extra_beds' => 1,
            'service_ids' => [$breakfast->getId()->toRfc4122()],
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED, $this->client->getResponse()->getContent());
        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertTrue($response['success']);

        // 3 Nächte à 150 € + 50 € Reinigung + 1 Aufbettung à 35 € × 3 Nächte
        // + Kurtaxe (Pflicht) 2 € × 3 Pers. × 3 Nächte + Frühstück (Override) 15 € × 3 Pers. × 3 Nächte
        $this->assertEquals(450 + 50 + 105 + 18 + 135, $response['total_price']);

        /** @var \App\Entity\Booking $booking */
        $booking = $this->entityManager->getRepository(\App\Entity\Booking::class)
            ->find($response['booking_id']);
        $this->assertSame(1, $booking->getExtraBeds());
        $this->assertSame(3, $booking->getGuestCount());

        $bookingServices = $booking->getBookingServices()->getValues();
        $this->assertCount(2, $bookingServices);

        $byName = [];
        foreach ($bookingServices as $bs) {
            $byName[$bs->getServiceName()] = $bs;
        }
        $this->assertSame('2.00', $byName['Kurtaxe']->getUnitPrice());
        $this->assertSame(9, $byName['Kurtaxe']->getQuantity());
        $this->assertSame('18.00', $byName['Kurtaxe']->getTotalPrice());
        $this->assertSame('15.00', $byName['Frühstück']->getUnitPrice());
        $this->assertSame(9, $byName['Frühstück']->getQuantity());
        $this->assertSame('135.00', $byName['Frühstück']->getTotalPrice());
    }

    public function testExtraBedsBeyondRoomConfigurationAreRejected(): void
    {
        $room = $this->createRoom();

        $this->client->request('POST', '/api/bookings', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2031-06-01',
            'end_date' => '2031-06-04',
            'guest_name' => 'Max Mustermann',
            'guest_email' => 'max@example.com',
            'extra_beds' => 3,
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertFalse($response['success']);
        $this->assertSame('INVALID_EXTRA_BEDS', $response['error']);
    }

    public function testGuestCountMayExceedCapacityOnlyWithExtraBeds(): void
    {
        $room = $this->createRoom();

        // 3 Gäste ohne Aufbettung: Kapazität 2 ist überschritten
        $this->client->request('POST', '/api/bookings', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2031-06-01',
            'end_date' => '2031-06-04',
            'guest_name' => 'Max Mustermann',
            'guest_email' => 'max@example.com',
            'guest_count' => 3,
        ]));
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertSame('INVALID_GUEST_COUNT', json_decode($this->client->getResponse()->getContent(), true)['error']);

        // 3 Gäste mit einer Aufbettung: Kapazität 2 + 1 = 3 reicht aus
        $this->client->request('POST', '/api/bookings', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2031-06-01',
            'end_date' => '2031-06-04',
            'guest_name' => 'Max Mustermann',
            'guest_email' => 'max@example.com',
            'guest_count' => 3,
            'extra_beds' => 1,
        ]));
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $this->assertTrue(json_decode($this->client->getResponse()->getContent(), true)['success']);
    }

    public function testUnassignedServiceIsRejected(): void
    {
        $room = $this->createRoom();
        $service = $this->createService('Massage', ServicePricingType::PerAccommodation, '45.00', false);
        $this->entityManager->flush();

        $this->client->request('POST', '/api/bookings', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2031-06-01',
            'end_date' => '2031-06-04',
            'guest_name' => 'Max Mustermann',
            'guest_email' => 'max@example.com',
            'service_ids' => [$service->getId()->toRfc4122()],
        ]));

        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertSame('SERVICE_NOT_AVAILABLE', $response['error']);
    }

    private function createRoom(): Room
    {
        $room = new Room();
        $room->setName('Wohnung Extras');
        $room->setSlug('wohnung-extras-' . uniqid());
        $room->setCapacity(2);
        $room->setBasePrice('100.00');
        $room->setCleaningFee('50.00');
        $room->setExtraBeds(2);
        $room->setExtraBedPrice('25.00');
        $room->setIsActive(true);
        $this->entityManager->persist($room);
        $this->entityManager->flush();

        return $room;
    }

    private function createService(string $name, ServicePricingType $pricingType, string $basePrice, bool $isRequired): Service
    {
        $service = new Service();
        $service->setName($name);
        $service->setPricingType($pricingType);
        $service->setBasePrice($basePrice);
        $service->setIsRequired($isRequired);
        $service->setIsActive(true);
        $this->entityManager->persist($service);

        return $service;
    }

    private function assign(Room $room, Service $service): void
    {
        $assignment = new RoomService();
        $assignment->setRoom($room);
        $assignment->setService($service);
        $this->entityManager->persist($assignment);
    }
}
