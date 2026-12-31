<?php
declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Booking;
use App\Entity\Room;
use App\Enum\BookingStatus;
use App\Repository\BookingRepository;
use App\Service\ICalSyncService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Uid\Uuid;

/**
 * Die drei klassischen Import-Lücken im Portal-Abgleich:
 * Umbuchungen nachziehen, Konflikte warnen, verschwundene Buchungen freigeben.
 */
class ICalSyncServiceSyncGapsTest extends TestCase
{
    public function testRescheduledEventMovesExistingBooking(): void
    {
        $room = $this->createRoom('booking');
        $existing = $this->createExternalBooking($room, 'test-booking-1@booking.com', '2035-03-20', '2035-03-23');

        // Derselbe Gast auf dem Portal verschoben: 20.–23.3. → 20.–23.4.
        $feed = str_replace(['20350320', '20350323'], ['20350420', '20350423'], $this->bookingFixture());

        /** @var BookingRepository&MockObject $bookingRepository */
        $bookingRepository = $this->createMock(BookingRepository::class);
        $bookingRepository->method('findOneBy')->willReturn($existing);
        $bookingRepository->method('findConflicts')->willReturn([]);
        $bookingRepository->method('findActiveExternalForRoom')->willReturn([$existing]);

        /** @var EntityManagerInterface&MockObject $entityManager */
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $service = $this->createService($bookingRepository, $entityManager, $this->createMock(LoggerInterface::class), $feed);

        $this->assertSame([], $service->syncRoomCalendar($room));

        $this->assertSame('2035-04-20', $existing->getStartDate()->format('Y-m-d'));
        $this->assertSame('2035-04-23', $existing->getEndDate()->format('Y-m-d'));
        $this->assertSame('confirmed', $existing->getStatus(), 'Umbuchung darf den Status nicht ändern');
    }

    public function testUnchangedEventDatesLeaveExistingBookingUntouched(): void
    {
        $room = $this->createRoom('booking');
        $existing = $this->createExternalBooking($room, 'test-booking-1@booking.com', '2035-03-20', '2035-03-23');

        /** @var BookingRepository&MockObject $bookingRepository */
        $bookingRepository = $this->createMock(BookingRepository::class);
        $bookingRepository->method('findOneBy')->willReturn($existing);
        $bookingRepository->method('findActiveExternalForRoom')->willReturn([$existing]);

        /** @var EntityManagerInterface&MockObject $entityManager */
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->never())->method('flush');

        $service = $this->createService($bookingRepository, $entityManager, $this->createMock(LoggerInterface::class), $this->bookingFixture());

        $this->assertSame([], $service->syncRoomCalendar($room));
    }

    public function testOverlappingImportIsWarnedAndStillBlocks(): void
    {
        $room = $this->createRoom('booking');
        $conflicting = $this->createExternalBooking($room, 'web-booking@local', '2035-03-19', '2035-03-21');

        /** @var BookingRepository&MockObject $bookingRepository */
        $bookingRepository = $this->createMock(BookingRepository::class);
        $bookingRepository->method('findOneBy')->willReturn(null);
        $bookingRepository->method('findConflicts')->willReturn([$conflicting]);
        $bookingRepository->method('findActiveExternalForRoom')->willReturn([]);

        /** @var LoggerInterface&MockObject $logger */
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            'External booking overlaps existing bookings',
            self::callback(static fn (array $context) => ($context['conflicting_booking_ids'][0] ?? null) === $conflicting->getId()->toRfc4122())
        );

        $service = $this->createService($bookingRepository, $this->createMock(EntityManagerInterface::class), $logger, $this->bookingFixture());

        $newBookings = $service->syncRoomCalendar($room);

        $this->assertCount(1, $newBookings, 'Überlappende Portal-Buchung muss trotzdem importiert werden');
    }

    public function testVanishedBookingIsReleased(): void
    {
        $room = $this->createRoom('booking');
        $vanished = $this->createExternalBooking($room, 'gone@booking.com', '2035-06-01', '2035-06-05');

        // Feed enthält nur eine andere Buchung – 'gone@booking.com' ist verschwunden
        $feed = str_replace('test-booking-1@booking.com', 'other@booking.com', $this->bookingFixture());

        /** @var BookingRepository&MockObject $bookingRepository */
        $bookingRepository = $this->createMock(BookingRepository::class);
        $bookingRepository->method('findOneBy')->willReturn(null);
        $bookingRepository->method('findActiveExternalForRoom')->willReturn([$vanished]);

        /** @var EntityManagerInterface&MockObject $entityManager */
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        /** @var LoggerInterface&MockObject $logger */
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with(
            'External booking vanished from portal calendar, released',
            self::callback(static fn (array $context) => $context['external_id'] === 'gone@booking.com')
        );

        $service = $this->createService($bookingRepository, $entityManager, $logger, $feed);

        $this->assertCount(1, $service->syncRoomCalendar($room));

        $this->assertSame(BookingStatus::CANCELLED->value, $vanished->getStatus(), 'Verschwundene Portal-Buchung muss freigegeben werden');
    }

    public function testPastVanishedBookingIsKeptForHistory(): void
    {
        $room = $this->createRoom('booking');
        $past = $this->createExternalBooking($room, 'past@booking.com', '2020-06-01', '2020-06-05');

        $feed = str_replace('test-booking-1@booking.com', 'other@booking.com', $this->bookingFixture());

        /** @var BookingRepository&MockObject $bookingRepository */
        $bookingRepository = $this->createMock(BookingRepository::class);
        $bookingRepository->method('findOneBy')->willReturn(null);
        $bookingRepository->method('findActiveExternalForRoom')->willReturn([$past]);

        /** @var EntityManagerInterface&MockObject $entityManager */
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects($this->once())->method('flush');

        $service = $this->createService($bookingRepository, $entityManager, $this->createMock(LoggerInterface::class), $feed);

        $service->syncRoomCalendar($room);

        $this->assertSame('confirmed', $past->getStatus(), 'Vergangene Buchungen bleiben für die Historie unangetastet');
    }

    private function createService(
        BookingRepository $bookingRepository,
        EntityManagerInterface $entityManager,
        LoggerInterface $logger,
        string $feed
    ): ICalSyncService {
        return new ICalSyncService(
            $bookingRepository,
            $entityManager,
            $logger,
            $this->createMock(\App\Service\SettingsService::class),
            new MockHttpClient(new MockResponse($feed))
        );
    }

    private function createRoom(string $channel): Room
    {
        $room = new Room();
        $room->setName('R');
        $room->setSlug('r-' . uniqid());
        $room->setCapacity(2);
        $room->setBasePrice('100.00');
        $room->setIsActive(true);
        $room->{'setIcalUrl' . ucfirst($channel)}('https://' . $channel . '.example.com/feed.ics');

        $id = new \ReflectionProperty(Room::class, 'id');
        $id->setAccessible(true);
        $id->setValue($room, Uuid::v4());

        return $room;
    }

    private function createExternalBooking(Room $room, string $externalId, string $start, string $end): Booking
    {
        $booking = new Booking();
        $booking->setRoom($room);
        $booking->setStartDate(new \DateTime($start));
        $booking->setEndDate(new \DateTime($end));
        $booking->setGuestName('External Guest');
        $booking->setGuestEmail('external@booking_com.com');
        $booking->setTotalPrice('0.0');
        $booking->setSource('booking_com');
        $booking->setStatus('confirmed');
        $booking->setExternalId($externalId);

        $id = new \ReflectionProperty(Booking::class, 'id');
        $id->setAccessible(true);
        $id->setValue($booking, Uuid::v4());

        return $booking;
    }

    private function bookingFixture(): string
    {
        $content = file_get_contents(__DIR__ . '/../../Fixtures/ical/booking_com_valid.ics');
        if ($content === false) {
            $this->fail('Could not read iCal fixture file');
        }

        return $content;
    }
}
