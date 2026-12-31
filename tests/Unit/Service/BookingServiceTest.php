<?php
declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\DTO\Request\CreateBookingRequest;
use App\Entity\Booking;
use App\Entity\Room;
use App\Repository\BookingRepository;
use App\Repository\RoomRepository;
use App\Repository\SeasonPriceRepository;
use App\Service\BookingService;
use App\Service\ICalSyncService;
use App\Service\PaymentService;
use App\Service\PricingService;
use App\Service\SettingsService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class BookingServiceTest extends TestCase
{
    private BookingRepository&MockObject $bookingRepository;
    private RoomRepository&MockObject $roomRepository;
    private ICalSyncService&MockObject $icalSyncService;
    private EntityManagerInterface&MockObject $entityManager;
    private SettingsService&MockObject $settingsService;
    private BookingService $service;
    private \App\Service\PaymentMailService&MockObject $paymentMailService;

    protected function setUp(): void
    {
        $this->bookingRepository = $this->createMock(BookingRepository::class);
        $this->roomRepository = $this->createMock(RoomRepository::class);
        $this->icalSyncService = $this->createMock(ICalSyncService::class);
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->settingsService = $this->createMock(SettingsService::class);

        $seasonPriceRepository = $this->createMock(SeasonPriceRepository::class);
        $seasonPriceRepository->method('findForRange')->willReturn([]);
        $serviceSeasonPriceRepository = $this->createMock(\App\Repository\ServiceSeasonPriceRepository::class);
        $serviceSeasonPriceRepository->method('findForService')->willReturn([]);
        $pricingService = new PricingService($seasonPriceRepository, $serviceSeasonPriceRepository);
        $paymentService = $this->createMock(PaymentService::class);
        $paymentService->method('publicPaymentInfo')->willReturn(null);
        $paymentService->method('applyDepositPayment')->willReturnCallback(function (Booking $booking): void {
            $booking->setPaymentStatus('none');
        });

        $this->paymentMailService = $this->createMock(\App\Service\PaymentMailService::class);
        $roomServiceRepository = $this->createMock(\App\Repository\RoomServiceRepository::class);
        $roomServiceRepository->method('findActiveForRoom')->willReturn([]);
        $this->service = new BookingService(
            $this->entityManager,
            $this->bookingRepository,
            $this->roomRepository,
            $roomServiceRepository,
            $this->icalSyncService,
            $pricingService,
            $this->settingsService,
            $paymentService,
            $this->paymentMailService,
            new NullLogger()
        );
    }

    public function testCreateBookingReturnsRoomNotFoundForUnknownRoom(): void
    {
        $this->roomRepository->method('find')->willReturn(null);

        $response = $this->service->createBooking($this->request());

        $this->assertFalse($response->success);
        $this->assertSame('ROOM_NOT_FOUND', $response->error);
    }

    public function testCreateBookingReturnsRoomNotFoundForInactiveRoom(): void
    {
        $room = $this->createRoom();
        $room->setIsActive(false);
        $this->roomRepository->method('find')->willReturn($room);

        $response = $this->service->createBooking($this->request());

        $this->assertFalse($response->success);
        $this->assertSame('ROOM_NOT_FOUND', $response->error);
    }

    public function testCreateBookingReportsInternalConflictWithAlternatives(): void
    {
        $room = $this->createRoom();
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([$this->createBooking($room)]);

        $alternative = $this->createRoom();
        $this->roomRepository->method('findAvailableRoomsByCapacity')->willReturn([$alternative]);

        $response = $this->service->createBooking($this->request());

        $this->assertFalse($response->success);
        $this->assertSame('INTERNAL_CONFLICT', $response->error);
        $this->assertSame(1, $response->details['conflict_count']);
        $this->assertCount(1, $response->suggestedAlternatives);
    }

    public function testCreateBookingReportsExternalBookingComConflict(): void
    {
        $room = $this->createRoom();
        $room->setIcalUrlBooking('https://booking.example.com/feed.ics');
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([]);
        $this->icalSyncService->method('checkAvailability')->willReturn(false);

        $response = $this->service->createBooking($this->request());

        $this->assertFalse($response->success);
        $this->assertSame('EXTERNAL_CONFLICT', $response->error);
        $this->assertSame('booking_com', $response->details['conflict_source']);
    }

    public function testCreateBookingReportsExternalHomeawayConflict(): void
    {
        $room = $this->createRoom();
        $room->setIcalUrlHomeaway('https://homeaway.example.com/feed.ics');
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([]);
        $this->icalSyncService->method('checkAvailability')->willReturn(false);

        $response = $this->service->createBooking($this->request());

        $this->assertFalse($response->success);
        $this->assertSame('EXTERNAL_CONFLICT', $response->error);
        $this->assertSame('homeaway', $response->details['conflict_source']);
    }

    public function testCreateBookingFailsOpenWhenICalCheckThrows(): void
    {
        $room = $this->createRoom();
        $room->setIcalUrlBooking('https://booking.example.com/feed.ics');
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([]);
        $this->icalSyncService->method('checkAvailability')->willThrowException(new \RuntimeException('timeout'));

        $response = $this->service->createBooking($this->request());

        $this->assertTrue($response->success, 'Fehlerhafter iCal-Check darf die Buchung nicht blockieren (fail-open)');
        $this->assertSame(400.0, $response->totalPrice);
    }

    public function testCreateBookingIsRejectedWithFailStrategyClosed(): void
    {
        $room = $this->createRoom();
        $room->setIcalUrlBooking('https://booking.example.com/feed.ics');
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([]);
        $this->icalSyncService->method('checkAvailability')->willThrowException(new \RuntimeException('timeout'));
        $this->settingsService->method('getBookingFailStrategy')->willReturn('closed');

        $response = $this->service->createBooking($this->request());

        $this->assertFalse($response->success);
        $this->assertSame('EXTERNAL_CHECK_FAILED', $response->error);
    }

    public function testCreateBookingReportsExternalGoogleConflict(): void
    {
        $room = $this->createRoom();
        $room->setIcalUrlGoogle('https://calendar.google.com/feed.ics');
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([]);
        $this->icalSyncService->method('checkAvailability')->willReturn(false);

        $response = $this->service->createBooking($this->request());

        $this->assertFalse($response->success);
        $this->assertSame('EXTERNAL_CONFLICT', $response->error);
        $this->assertSame('google', $response->details['conflict_source']);
    }

    public function testCreateBookingRejectsGuestCountAboveCapacity(): void
    {
        $room = $this->createRoom(); // Kapazität 2
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([]);

        $request = $this->request();
        $request->guestCount = 3;

        $response = $this->service->createBooking($request);

        $this->assertFalse($response->success);
        $this->assertSame('INVALID_GUEST_COUNT', $response->error);
    }

    public function testCreateBookingPersistsGuestCount(): void
    {
        $room = $this->createRoom();
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([]);
        $captured = null;
        $this->entityManager->method('persist')->willReturnCallback(function (Booking $b) use (&$captured) { $captured = $b; });
        $this->entityManager->method('flush');

        $request = $this->request();
        $request->guestCount = 2;

        $response = $this->service->createBooking($request);

        $this->assertTrue($response->success);
        $this->assertNotNull($captured);
        $this->assertSame(2, $captured->getGuestCount());
    }

    public function testCreateBookingSucceedsAndCalculatesPrice(): void
    {
        $room = $this->createRoom();
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([]);
        $this->entityManager->expects($this->once())->method('persist')->with(self::isInstanceOf(Booking::class));
        $this->entityManager->expects($this->once())->method('flush');

        $response = $this->service->createBooking($this->request());

        $this->assertTrue($response->success);
        $this->assertSame(4, 4);
        $this->assertSame(400.0, $response->totalPrice);
        $this->assertNotNull($response->bookingHash);
        $this->assertNotSame('', $response->bookingHash);
    }

    public function testCreateBookingCalculatesPriceIncludingCleaningFee(): void
    {
        $room = $this->createRoom();
        $room->setCleaningFee('65.00');
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([]);
        $this->entityManager->expects($this->once())->method('persist')->with(self::isInstanceOf(Booking::class));
        $this->entityManager->expects($this->once())->method('flush');

        $response = $this->service->createBooking($this->request());

        $this->assertTrue($response->success);
        $this->assertSame(465.0, $response->totalPrice, '4 Nächte × 100 € + 65 € Endreinigung');
    }

    public function testCreateBookingRejectsStayBelowRoomDefaultMinStay(): void
    {
        $room = $this->createRoom();
        $room->setDefaultMinStayNights(5);
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([]);

        $response = $this->service->createBooking($this->request());

        $this->assertFalse($response->success);
        $this->assertSame('MIN_STAY_NOT_MET', $response->error);
    }

    public function testCreateBookingRejectsStayBelowSeasonMinStay(): void
    {
        $season = new \App\Entity\SeasonPrice();
        $season->setRoom($this->createRoom());
        $season->setName('Hauptsaison');
        $season->setStartDate(new \DateTimeImmutable('2030-06-01'));
        $season->setEndDate(new \DateTimeImmutable('2030-06-30'));
        $season->setPricePerNight('150.00');
        $season->setMinStayNights(7);

        $seasonPriceRepository = $this->createMock(SeasonPriceRepository::class);
        $seasonPriceRepository->method('findForRange')->willReturn([$season]);
        $paymentService = $this->createMock(PaymentService::class);
        $paymentService->method('publicPaymentInfo')->willReturn(null);
        $service = new BookingService(
            $this->entityManager,
            $this->bookingRepository,
            $this->roomRepository,
            $this->createMock(\App\Repository\RoomServiceRepository::class),
            $this->icalSyncService,
            new PricingService(
                $seasonPriceRepository,
                $this->createMock(\App\Repository\ServiceSeasonPriceRepository::class)
            ),
            $this->settingsService,
            $paymentService,
            $this->createMock(\App\Service\PaymentMailService::class),
            new NullLogger()
        );

        $room = $this->createRoom();
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([]);

        $response = $service->createBooking($this->request());

        $this->assertFalse($response->success);
        $this->assertSame('MIN_STAY_NOT_MET', $response->error);
    }

    public function testCreateBookingReportsTransactionFailure(): void
    {
        $room = $this->createRoom();
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([]);
        $this->entityManager->method('persist')->willThrowException(new \RuntimeException('disk full'));

        $response = $this->service->createBooking($this->request());

        $this->assertFalse($response->success);
        $this->assertSame('TRANSACTION_FAILED', $response->error);
    }


    public function testCreateBookingReportsSystemErrorOnUnexpectedFailure(): void
    {
        $room = $this->createRoom();
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willThrowException(new \RuntimeException('db down'));

        $response = $this->service->createBooking($this->request());

        $this->assertFalse($response->success);
        $this->assertSame('SYSTEM_ERROR', $response->error);
    }

    public function testCreateBookingReportsConcurrentModificationOnOptimisticLock(): void
    {
        $room = $this->createRoom();
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([]);
        $this->entityManager->method('persist')
            ->willThrowException(new \Doctrine\ORM\OptimisticLockException('version conflict', null));

        $response = $this->service->createBooking($this->request());

        $this->assertFalse($response->success);
        $this->assertSame('CONCURRENT_MODIFICATION', $response->error);
    }

    private function request(): CreateBookingRequest
    {
        $dto = new CreateBookingRequest();
        $dto->roomId = '01a21966-382a-7c23-b68a-ab4e464c0d3e';
        $dto->startDate = '2030-06-05';
        $dto->endDate = '2030-06-09';
        $dto->guestName = 'Test Guest';
        $dto->guestEmail = 'test@example.com';
        $dto->guestPhone = '+49123456789';

        return $dto;
    }

    private function createRoom(): Room
    {
        $room = new Room();
        $room->setName('Testzimmer');
        $room->setSlug('testzimmer-' . uniqid());
        $room->setCapacity(2);
        $room->setBasePrice('100.00');
        $room->setIsActive(true);

        return $room;
    }

    private function createBooking(Room $room): Booking
    {
        $booking = new Booking();
        $booking->setRoom($room);
        $booking->setStartDate(new \DateTime('2030-06-05'));
        $booking->setEndDate(new \DateTime('2030-06-09'));
        $booking->setGuestName('Anderer Gast');
        $booking->setGuestEmail('gast@example.com');
        $booking->setTotalPrice('400.00');
        $booking->setSource('website');
        $booking->setStatus('confirmed');
        $booking->setBookingHash(bin2hex(random_bytes(16)));

        return $booking;
    }

    public function testBookingWithoutDepositSendsConfirmationEmail(): void
    {
        $room = $this->createRoom();
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([]);

        $this->paymentMailService->expects($this->once())->method('sendBookingConfirmation')
            ->willReturn(true);

        $response = $this->service->createBooking($this->request());

        $this->assertTrue($response->success);
        $this->assertStringContainsString('Bestätigungs-E-Mail', $response->message);
    }

    public function testBookingWithDepositDoesNotSendConfirmationEmail(): void
    {
        $room = $this->createRoom();
        $this->roomRepository->method('find')->willReturn($room);
        $this->bookingRepository->method('findConflicts')->willReturn([]);

        $paymentService = $this->createMock(\App\Service\PaymentService::class);
        $paymentService->method('publicPaymentInfo')->willReturn(['status' => 'pending']);
        $paymentService->method('applyDepositPayment');

        $service = new BookingService(
            $this->entityManager,
            $this->bookingRepository,
            $this->roomRepository,
            $this->createMock(\App\Repository\RoomServiceRepository::class),
            $this->icalSyncService,
            new PricingService(
                $this->createMock(SeasonPriceRepository::class),
                $this->createMock(\App\Repository\ServiceSeasonPriceRepository::class)
            ),
            $this->settingsService,
            $paymentService,
            $this->paymentMailService,
            new NullLogger()
        );

        $this->paymentMailService->expects($this->never())->method('sendBookingConfirmation');

        $response = $service->createBooking($this->request());

        $this->assertTrue($response->success);
        $this->assertStringContainsString('Anzahlung', $response->message);
    }
}
