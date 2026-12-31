<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\Booking;
use App\Entity\Room;
use App\DTO\Request\CreateBookingRequest;
use App\DTO\Response\BookingResponse;
use App\Repository\BookingRepository;
use App\Repository\RoomRepository;
use App\Repository\RoomServiceRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

class BookingService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private BookingRepository $bookingRepository,
        private RoomRepository $roomRepository,
        private RoomServiceRepository $roomServiceRepository,
        private ICalSyncService $icalSyncService,
        private PricingService $pricingService,
        private SettingsService $settingsService,
        private PaymentService $paymentService,
        private PaymentMailService $paymentMailService,
        private LoggerInterface $logger,
    ) {}

    public function createBooking(CreateBookingRequest $request): BookingResponse
    {
        try {
            // 1. Find and validate room
            $room = $this->roomRepository->find($request->roomId);
            if (!$room || !$room->isActive()) {
                return new BookingResponse(
                    success: false,
                    error: 'ROOM_NOT_FOUND',
                    message: 'Zimmer nicht gefunden oder nicht verfügbar.'
                );
            }

            // 2. Parse dates
            $startDate = new \DateTime($request->startDate);
            $endDate = new \DateTime($request->endDate);

            // 3. Check internal database conflicts
            $conflicts = $this->bookingRepository->findConflicts(
                $request->roomId,
                $startDate,
                $endDate
            );

            if (!empty($conflicts)) {
                $this->logger->info('Internal booking conflict detected', [
                    'room_id' => $request->roomId,
                    'requested_dates' => [$request->startDate, $request->endDate],
                    'conflicts' => array_map(fn($b) => $b->getId()?->toRfc4122(), $conflicts),
                ]);

                return new BookingResponse(
                    success: false,
                    error: 'INTERNAL_CONFLICT',
                    message: 'Der Zeitraum ist bereits belegt.',
                    details: ['conflict_count' => count($conflicts)],
                    suggestedAlternatives: $this->findAlternativeRooms($room, $startDate, $endDate)
                );
            }

            // 4. Validate guest count against capacity (inkl. Aufbettungen)
            $guestCount = $request->guestCount;
            $extraBeds = $request->extraBeds ?? 0;
            $roomExtraBeds = $room->getExtraBeds() ?? 0;

            if ($extraBeds < 0 || $extraBeds > $roomExtraBeds) {
                return new BookingResponse(
                    success: false,
                    error: 'INVALID_EXTRA_BEDS',
                    message: sprintf('Anzahl Aufbettungen muss zwischen 0 und %d liegen.', $roomExtraBeds)
                );
            }

            $totalCapacity = $room->getCapacity() + $extraBeds;
            if ($guestCount !== null && ($guestCount < 1 || $guestCount > $totalCapacity)) {
                return new BookingResponse(
                    success: false,
                    error: 'INVALID_GUEST_COUNT',
                    message: sprintf('Personenzahl muss zwischen 1 und %d liegen.', $totalCapacity)
                );
            }

            // 4a. Gewählte Services auflösen (Pflichtservices automatisch, optionale nur bei Zuweisung)
            $guestsForPricing = $guestCount ?? 1;
            $serviceResult = $this->resolveBookingServices($room, $request->serviceIds, $startDate, $endDate, $guestsForPricing);
            if (!$serviceResult['success']) {
                return new BookingResponse(
                    success: false,
                    error: $serviceResult['error'],
                    message: $serviceResult['message']
                );
            }
            /** @var array<\App\Entity\BookingService> $bookingServices */
            $bookingServices = $serviceResult['booking_services'];

            // 4b. Enforce minimum stay (season override or room default)
            $nights = (int) (($endDate->getTimestamp() - $startDate->getTimestamp()) / 86400);
            $minStay = $this->pricingService->effectiveMinStayNights($room, $startDate);
            if ($minStay !== null && $nights < $minStay) {
                return new BookingResponse(
                    success: false,
                    error: 'MIN_STAY_NOT_MET',
                    message: sprintf('Mindestaufenthalt: %d %s.', $minStay, $minStay === 1 ? 'Nacht' : 'Nächte')
                );
            }

            // 5. ⚠️ CRITICAL: Real-time iCal check
            $icalCheckResult = $this->performICalCheck($room, $startDate, $endDate);
            if (!$icalCheckResult['success']) {
                return new BookingResponse(
                    success: false,
                    error: $icalCheckResult['error'],
                    message: $icalCheckResult['message'],
                    details: $icalCheckResult['details'] ?? null
                );
            }

            // 6. Calculate total price (seasonal nightly prices + cleaning fee + extra beds + services)
            $total = $this->pricingService->totalPrice($room, $startDate, $endDate)
                + $this->pricingService->extraBedTotal($room, $startDate, $endDate, $extraBeds)
                + array_sum(array_map(fn (\App\Entity\BookingService $bs) => (float) $bs->getTotalPrice(), $bookingServices));
            $totalPrice = number_format($total, 2, '.', '');

            // 7. Create booking with transaction + optimistic locking
            return $this->createBookingTransaction($room, $request, $startDate, $endDate, $totalPrice, $guestCount, $extraBeds, $bookingServices);

        } catch (\Exception $e) {
            $this->logger->error('Booking creation failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return new BookingResponse(
                success: false,
                error: 'SYSTEM_ERROR',
                message: 'Es ist ein Fehler aufgetreten. Bitte versuchen Sie es erneut oder kontaktieren Sie den Support.'
            );
        }
    }

    private function performICalCheck(Room $room, \DateTimeInterface $start, \DateTimeInterface $end): array
    {
        $checkResults = [];

        $channels = [
            ['url' => $room->getIcalUrlBooking(), 'key' => 'booking_com', 'label' => 'Booking.com'],
            ['url' => $room->getIcalUrlHomeaway(), 'key' => 'homeaway', 'label' => 'HomeAway'],
            ['url' => $room->getIcalUrlGoogle(), 'key' => 'google', 'label' => 'Google Kalender'],
        ];

        foreach ($channels as $channel) {
            if (!$channel['url']) {
                continue;
            }

            try {
                $available = $this->icalSyncService->checkAvailability($channel['url'], $start, $end);

                if (!$available) {
                    return [
                        'success' => false,
                        'error' => 'EXTERNAL_CONFLICT',
                        'message' => sprintf('Der Zeitraum ist über %s bereits reserviert.', $channel['label']),
                        'details' => ['conflict_source' => $channel['key']],
                    ];
                }
                $checkResults[$channel['key']] = 'available';
            } catch (\Exception $e) {
                $this->logger->error(sprintf('%s iCal check failed', $channel['label']), [
                    'room_id' => $room->getId()?->toRfc4122(),
                    'error' => $e->getMessage(),
                ]);

                if ($this->settingsService->getBookingFailStrategy() === 'closed') {
                    return [
                        'success' => false,
                        'error' => 'EXTERNAL_CHECK_FAILED',
                        'message' => sprintf('Verfügbarkeit konnte nicht über %s geprüft werden. Buchung wurde abgelehnt (BOOKING_FAIL_STRATEGY=closed).', $channel['label']),
                        'details' => ['failed_source' => $channel['key']],
                    ];
                }

                $checkResults[$channel['key']] = 'check_failed';
            }
        }

        // If we have no iCal URLs or all checks passed/failed-open, return success
        return ['success' => true, 'checks' => $checkResults];
    }

    /**
     * Löst die Services einer Buchung auf: Alle dem Raum zugewiesenen
     * Pflichtservices werden automatisch hinzugefügt, optionale Services
     * nur wenn ihre ID explizit gewählt wurde. Preise werden zum
     * Buchungszeitpunkt eingefroren (Snapshot).
     *
     * @param array<string> $serviceIds
     * @return array{success: bool, booking_services?: array, error?: string, message?: string}
     */
    private function resolveBookingServices(
        \App\Entity\Room $room,
        array $serviceIds,
        \DateTimeInterface $startDate,
        \DateTimeInterface $endDate,
        int $guests
    ): array {
        /** @var array<\App\Entity\RoomService> $assignments */
        $assignments = $this->roomServiceRepository->findActiveForRoom($room);

        $bookingServices = [];
        $assignedById = [];
        foreach ($assignments as $assignment) {
            $service = $assignment->getService();
            $assignedById[$service->getId()?->toRfc4122()] = $service;

            if ($service->isRequired()) {
                $bookingServices[] = $this->pricingService->buildBookingService($service, $room, $startDate, $endDate, $guests);
            }
        }

        foreach (array_unique($serviceIds) as $serviceId) {
            $service = $assignedById[$serviceId] ?? null;

            if ($service === null) {
                return ['success' => false, 'error' => 'SERVICE_NOT_AVAILABLE', 'message' => 'Einer der gewählten Services ist für diese Unterkunft nicht verfügbar.'];
            }

            if ($service->isRequired()) {
                continue;
            }

            $bookingServices[] = $this->pricingService->buildBookingService($service, $room, $startDate, $endDate, $guests);
        }

        return ['success' => true, 'booking_services' => $bookingServices];
    }

    private function createBookingTransaction(
        Room $room,
        CreateBookingRequest $request,
        \DateTimeInterface $startDate,
        \DateTimeInterface $endDate,
        string $totalPrice,
        ?int $guestCount = null,
        int $extraBeds = 0,
        array $bookingServices = []
    ): BookingResponse {
        $this->entityManager->beginTransaction();

        try {
            // Parallele Buchungen desselben Zimmers warten hier.
            $this->entityManager->lock($room, LockMode::PESSIMISTIC_WRITE);

            if ($this->bookingRepository->findConflicts($request->roomId, $startDate, $endDate) !== []) {
                $this->entityManager->rollback();

                return new BookingResponse(
                    success: false,
                    error: 'INTERNAL_CONFLICT',
                    message: 'Der Zeitraum ist bereits belegt.'
                );
            }

            $booking = new Booking();
            $booking->setRoom($room);
            $booking->setStartDate($startDate);
            $booking->setEndDate($endDate);
            $booking->setGuestName($request->guestName);
            $booking->setGuestEmail($request->guestEmail);
            $booking->setGuestPhone($request->guestPhone);
            $booking->setGuestCount($guestCount);
            $booking->setExtraBeds($extraBeds > 0 ? $extraBeds : null);
            $booking->setTotalPrice($totalPrice);
            $booking->setSource('website');
            $booking->setStatus('confirmed');
            $booking->setBookingHash(bin2hex(random_bytes(32)));

            foreach ($bookingServices as $bookingService) {
                $booking->addBookingService($bookingService);
            }

            $this->entityManager->persist($booking);
            $this->entityManager->flush();
            $this->entityManager->commit();

            // Anzahlungspflicht (falls aktiviert): Status "wartet auf Zahlung",
            // Anzahlungsrechnung und Anforderungs-E-Mail.
            $this->paymentService->applyDepositPayment($booking);
            $paymentInfo = $this->paymentService->publicPaymentInfo($booking);

            $confirmationSent = false;
            if ($paymentInfo === null) {
                // Ohne Anzahlungspflicht erhält der Gast eine Buchungsbestätigung.
                $confirmationSent = $this->paymentMailService->sendBookingConfirmation($booking);
            }

            $this->logger->info('Booking created successfully', [
                'booking_id' => $booking->getId()?->toRfc4122(),
                'room_id' => $room->getId()?->toRfc4122(),
                'guest_email' => \App\Support\PiiMask::email($request->guestEmail),
            ]);

            return new BookingResponse(
                success: true,
                bookingId: $booking->getId()?->toRfc4122(),
                bookingHash: $booking->getBookingHash(),
                totalPrice: (float) $totalPrice,
                message: $paymentInfo !== null
                    ? 'Reservierung vorgenommen. Bitte Anzahlung überweisen.'
                    : ($confirmationSent
                        ? 'Buchung erfolgreich erstellt. Eine Bestätigungs-E-Mail wurde an Sie versendet.'
                        : 'Buchung erfolgreich erstellt.'),
                details: $paymentInfo !== null ? ['payment' => $paymentInfo] : []
            );

        } catch (OptimisticLockException $e) {
            $this->entityManager->rollback();

            $this->logger->warning('Optimistic lock failure during booking', [
                'room_id' => $room->getId()?->toRfc4122(),
            ]);

            return new BookingResponse(
                success: false,
                error: 'CONCURRENT_MODIFICATION',
                message: 'Die Verfügbarkeit hat sich geändert. Bitte aktualisieren und erneut versuchen.'
            );
        } catch (\Exception $e) {
            $this->entityManager->rollback();

            $this->logger->error('Transaction failed', [
                'error' => $e->getMessage(),
                'room_id' => $room->getId()?->toRfc4122(),
            ]);

            return new BookingResponse(
                success: false,
                error: 'TRANSACTION_FAILED',
                message: 'Die Buchung konnte nicht abgeschlossen werden. Bitte versuchen Sie es erneut.'
            );
        }
    }

    /**
     * Legt eine manuelle Buchung oder Blockierung aus dem Admin an.
     *
     * @return array{success: bool, booking?: Booking, error?: string, message?: string, errors?: array<string,string>}
     */
    public function createManualBooking(
        Room $room,
        \DateTimeInterface $startDate,
        \DateTimeInterface $endDate,
        string $guestName,
        string $guestEmail,
        ?string $guestPhone = null,
        ?int $guestCount = null,
        ?string $notes = null,
        string $status = 'confirmed'
    ): array {
        if ($endDate <= $startDate) {
            return ['success' => false, 'error' => 'INVALID_DATE_RANGE', 'message' => 'Das Enddatum muss nach dem Startdatum liegen.'];
        }

        if ($status !== 'blocked' && $status !== 'cancelled') {
            if ($guestCount !== null && ($guestCount < 1 || $guestCount > $room->getCapacity())) {
                return ['success' => false, 'error' => 'INVALID_GUEST_COUNT', 'message' => sprintf('Personenzahl muss zwischen 1 und %d liegen.', $room->getCapacity())];
            }
        }

        if ($status !== 'blocked') {
            $icalCheck = $this->performICalCheck($room, $startDate, $endDate);
            if (!$icalCheck['success']) {
                return ['success' => false, 'error' => $icalCheck['error'], 'message' => $icalCheck['message']];
            }
        }

        $totalPrice = $status === 'blocked'
            ? '0.00'
            : number_format($this->pricingService->totalPrice($room, $startDate, $endDate), 2, '.', '');

        $booking = new Booking();
        $booking->setRoom($room);
        $booking->setStartDate(\DateTime::createFromInterface($startDate));
        $booking->setEndDate(\DateTime::createFromInterface($endDate));
        $booking->setGuestName($guestName);
        $booking->setGuestEmail($guestEmail);
        $booking->setGuestPhone($guestPhone);
        $booking->setGuestCount($guestCount);
        $booking->setNotes($notes);
        $booking->setTotalPrice($totalPrice);
        $booking->setSource('manual');
        $booking->setStatus($status);
        $booking->setBookingHash(bin2hex(random_bytes(32)));

        try {
            $this->entityManager->beginTransaction();
            $this->entityManager->lock($room, LockMode::PESSIMISTIC_WRITE);

            if ($this->bookingRepository->findConflicts($room->getId()?->toRfc4122(), $startDate, $endDate) !== []) {
                $this->entityManager->rollback();

                return ['success' => false, 'error' => 'INTERNAL_CONFLICT', 'message' => 'Der Zeitraum ist bereits belegt.'];
            }

            $this->entityManager->persist($booking);
            $this->entityManager->flush();
            $this->entityManager->commit();

            if ($status !== 'blocked' && $status !== 'cancelled') {
                $this->paymentService->applyDepositPayment($booking);
            }
        } catch (\Exception $e) {
            if ($this->entityManager->getConnection()->isTransactionActive()) {
                $this->entityManager->rollback();
            }
            $this->logger->error('Manual booking creation failed', ['error' => $e->getMessage()]);

            return ['success' => false, 'error' => 'TRANSACTION_FAILED', 'message' => 'Buchung konnte nicht gespeichert werden.'];
        }

        $this->logger->info('Manual booking created', [
            'booking_id' => $booking->getId()?->toRfc4122(),
            'room_id' => $room->getId()?->toRfc4122(),
            'status' => $status,
        ]);

        return ['success' => true, 'booking' => $booking];
    }

    /**
     * Ändert die Daten einer bestehenden Buchung inklusive Overbooking-Prüfung
     * und Neuberechnung des Gesamtpreises.
     *
     * @return array{success: bool, booking?: Booking, error?: string, message?: string}
     */
    public function updateBookingDates(Booking $booking, \DateTimeInterface $startDate, \DateTimeInterface $endDate): array
    {
        if ($endDate <= $startDate) {
            return ['success' => false, 'error' => 'INVALID_DATE_RANGE', 'message' => 'Das Enddatum muss nach dem Startdatum liegen.'];
        }

        $unchanged = $booking->getStartDate()->format('Y-m-d') === $startDate->format('Y-m-d')
            && $booking->getEndDate()->format('Y-m-d') === $endDate->format('Y-m-d');

        if (!$unchanged) {
            if ($booking->getStatus() !== 'blocked') {
                $icalCheck = $this->performICalCheck($booking->getRoom(), $startDate, $endDate);
                if (!$icalCheck['success']) {
                    return ['success' => false, 'error' => $icalCheck['error'], 'message' => $icalCheck['message']];
                }
            }

            try {
                $this->entityManager->beginTransaction();
                $this->entityManager->lock($booking->getRoom(), LockMode::PESSIMISTIC_WRITE);

                $conflicts = array_filter(
                    $this->bookingRepository->findConflicts($booking->getRoom()->getId()?->toRfc4122(), $startDate, $endDate),
                    fn (Booking $b) => $b->getId()?->toRfc4122() !== $booking->getId()?->toRfc4122()
                );

                if (!empty($conflicts)) {
                    $this->entityManager->rollback();

                    return ['success' => false, 'error' => 'INTERNAL_CONFLICT', 'message' => 'Der neue Zeitraum ist bereits belegt.'];
                }

                $booking->setStartDate(\DateTime::createFromInterface($startDate));
                $booking->setEndDate(\DateTime::createFromInterface($endDate));

                if ($booking->getStatus() !== 'blocked') {
                    $total = $this->pricingService->totalPrice($booking->getRoom(), $startDate, $endDate)
                        + $this->pricingService->extraBedTotal($booking->getRoom(), $startDate, $endDate, $booking->getExtraBeds() ?? 0);

                    foreach ($booking->getBookingServices() as $bookingService) {
                        $service = $bookingService->getService();
                        if ($service !== null && $service->isActive()) {
                            $rebuilt = $this->pricingService->buildBookingService(
                                $service,
                                $booking->getRoom(),
                                $startDate,
                                $endDate,
                                $booking->getGuestCount() ?? 1
                            );
                            $bookingService->setUnitPrice($rebuilt->getUnitPrice());
                            $bookingService->setQuantity($rebuilt->getQuantity());
                            $bookingService->setTotalPrice($rebuilt->getTotalPrice());
                        }
                        $total += (float) $bookingService->getTotalPrice();
                    }

                    $booking->setTotalPrice(number_format($total, 2, '.', ''));
                }

                $this->entityManager->flush();
                $this->entityManager->commit();
            } catch (\Exception $e) {
                if ($this->entityManager->getConnection()->isTransactionActive()) {
                    $this->entityManager->rollback();
                }
                $this->logger->error('Booking date update failed', ['error' => $e->getMessage()]);

                return ['success' => false, 'error' => 'TRANSACTION_FAILED', 'message' => 'Die Buchung konnte nicht aktualisiert werden. Bitte versuchen Sie es erneut.'];
            }
        }

        return ['success' => true, 'booking' => $booking];
    }

    private function findAlternativeRooms(Room $currentRoom, \DateTimeInterface $start, \DateTimeInterface $end): array
    {
        // Find rooms with similar capacity that are available
        $alternativeRooms = $this->roomRepository->findAvailableRoomsByCapacity(
            $currentRoom->getCapacity(),
            $start,
            $end,
            3 // Limit to 3 suggestions
        );

        return array_map(fn(Room $room) => [
            'room_id' => $room->getId()?->toRfc4122(),
            'room_name' => $room->getName(),
            'capacity' => $room->getCapacity(),
            'base_price' => $room->getBasePrice(),
        ], $alternativeRooms);
    }
}