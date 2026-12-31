<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\Booking;
use App\Entity\Room;
use App\Enum\BookingStatus;
use App\Repository\BookingRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Sabre\VObject\Reader;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Component\VEvent;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class ICalSyncService
{
    public function __construct(
        private BookingRepository $bookingRepository,
        private EntityManagerInterface $entityManager,
        private LoggerInterface $logger,
        private SettingsService $settingsService,
        private ?HttpClientInterface $httpClient = null,
        private ?CacheInterface $icalCache = null,
    ) {
    }

    /**
     * Ruft den iCal-Feed ab und parst die enthaltenen VEVENTs.
     *
     * Der Feed-Inhalt wird pro URL für die konfigurierte ICAL_CACHE_TTL-Sekunden
     * gecacht, damit Echtzeit-Verfügbarkeits- und Buchungsprüfungen nicht bei
     * jeder Anfrage externe Feeds abrufen müssen (TTL 0 = kein Caching).
     *
     * @return VEvent[]
     */
    public function fetchAndParseICal(string $icalUrl): array
    {
        $icalContent = $this->fetchIcalContent($icalUrl);

        /** @var VCalendar $calendar */
        $calendar = Reader::read($icalContent);

        // select() liefert alle VEVENTs; der Property-Zugriff ->VEVENT
        // gibt bei mehreren Events nur das erste zurück.
        $events = [];
        foreach ($calendar->select('VEVENT') as $event) {
            if ($event instanceof VEvent) {
                $events[] = $event;
            }
        }

        return $events;
    }

    private function fetchIcalContent(string $icalUrl): string
    {
        $ttl = $this->settingsService->getIcalCacheTtl();

        if ($ttl > 0 && $this->icalCache !== null) {
            /** @var string $content */
            $content = $this->icalCache->get(
                'ical_feed_' . sha1($icalUrl),
                function () use ($icalUrl): string {
                    return $this->downloadIcalContent($icalUrl);
                },
                $ttl
            );

            return $content;
        }

        return $this->downloadIcalContent($icalUrl);
    }

    private function downloadIcalContent(string $icalUrl): string
    {
        $client = $this->httpClient ?? HttpClient::create([
            'timeout' => $this->settingsService->getIcalFetchTimeout(),
        ]);
        $response = $client->request('GET', $icalUrl);

        return $response->getContent();
    }

    /**
     * @return Booking[]
     */
    public function syncRoomCalendar(Room $room): array
    {
        $newBookings = [];

        if ($room->getIcalUrlBooking()) {
            try {
                $events = $this->fetchAndParseICal($room->getIcalUrlBooking());
                $newBookings = array_merge(
                    $newBookings,
                    $this->processEvents($room, $events, 'booking_com')
                );
                $room->setLastSyncBooking(new \DateTime());
                $room->setLastSyncErrorBooking(null);
            } catch (\Exception $e) {
                $room->setLastSyncErrorBooking(mb_substr($e->getMessage(), 0, 1000));
                $this->logger->error('Booking.com sync failed', [
                    'room_id' => $room->getId(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($room->getIcalUrlHomeaway()) {
            try {
                $events = $this->fetchAndParseICal($room->getIcalUrlHomeaway());
                $newBookings = array_merge(
                    $newBookings,
                    $this->processEvents($room, $events, 'homeaway')
                );
                $room->setLastSyncHomeaway(new \DateTime());
                $room->setLastSyncErrorHomeaway(null);
            } catch (\Exception $e) {
                $room->setLastSyncErrorHomeaway(mb_substr($e->getMessage(), 0, 1000));
                $this->logger->error('HomeAway sync failed', [
                    'room_id' => $room->getId(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($room->getIcalUrlGoogle()) {
            try {
                $events = $this->fetchAndParseICal($room->getIcalUrlGoogle());
                $newBookings = array_merge(
                    $newBookings,
                    $this->processEvents($room, $events, 'google')
                );
                $room->setLastSyncGoogle(new \DateTime());
                $room->setLastSyncErrorGoogle(null);
            } catch (\Exception $e) {
                $room->setLastSyncErrorGoogle(mb_substr($e->getMessage(), 0, 1000));
                $this->logger->error('Google sync failed', [
                    'room_id' => $room->getId(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $newBookings;
    }

    /**
     * @param VEvent[] $events
     * @return Booking[]
     */
    private function processEvents(Room $room, array $events, string $source): array
    {
        $newBookings = [];
        $dirty = false;

        // UID => geparstes Event, für Abgleich vorhandener Buchungen
        $feedUids = [];

        foreach ($events as $event) {
            $uid = (string) ($event->UID ?? '');

            if ($uid === '') {
                continue;
            }

            try {
                $startImmutable = $event->DTSTART?->getDateTime();
                $endImmutable = $event->DTEND?->getDateTime();
            } catch (\Exception $e) {
                $this->logger->error('Failed to parse event dates', [
                    'uid' => $uid,
                    'error' => $e->getMessage(),
                ]);
                continue;
            }

            $feedUids[$uid] = $event;

            $existing = $this->bookingRepository->findOneBy([
                'externalId' => $uid,
                'source' => $source,
            ]);

            if ($existing) {
                $dirty = $this->syncExistingBooking($room, $existing, $event, $source) || $dirty;
                continue;
            }

            if (strtoupper((string) ($event->STATUS ?? '')) === 'CANCELLED') {
                continue;
            }

            if (!$startImmutable || !$endImmutable) {
                continue;
            }

            try {
                $startDate = \DateTime::createFromInterface($startImmutable);
                $endDate = \DateTime::createFromInterface($endImmutable);

                $this->warnOnConflict($room, $startDate, $endDate, null, $uid, $source);

                $summary = (string) ($event->SUMMARY ?? '');
                $guestName = $this->extractGuestName($summary);

                $booking = new Booking();
                $booking->setRoom($room);
                $booking->setStartDate($startDate);
                $booking->setEndDate($endDate);
                $booking->setGuestName($guestName ?? 'External Guest');
                $booking->setGuestEmail('external@' . $source . '.com');
                $booking->setTotalPrice("0.0");
                $booking->setSource($source);
                $booking->setStatus('confirmed');
                $booking->setExternalId($uid);
                $booking->setBookingHash(bin2hex(random_bytes(32)));

                $this->entityManager->persist($booking);
                $newBookings[] = $booking;
                $dirty = true;

                $this->logger->info('External booking imported', [
                    'room_id' => $room->getId(),
                    'source' => $source,
                    'external_id' => $uid,
                ]);
            } catch (\Exception $e) {
                $this->logger->error('Failed to process event', [
                    'uid' => $uid,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Buchungen, die nicht mehr im Portal-Kalender stehen, freigeben
        $dirty = $this->releaseVanishedBookings($room, $source, $feedUids) || $dirty;

        if ($dirty) {
            $this->entityManager->flush();
        }

        return $newBookings;
    }

    /**
     * Bestehende External-Buchung mit dem Feed-Event abgleichen:
     * Storno-Status übernehmen und Umbuchungen (geänderte Daten) nachziehen.
     *
     * @return bool true, wenn die Buchung verändert wurde (flush erforderlich)
     */
    private function syncExistingBooking(Room $room, Booking $existing, VEvent $event, string $source): bool
    {
        $isCancelled = strtoupper((string) ($event->STATUS ?? '')) === 'CANCELLED';

        if ($isCancelled && $existing->getStatus() !== BookingStatus::CANCELLED->value) {
            $existing->setStatus(BookingStatus::CANCELLED->value);
            $this->logger->info('External booking cancelled on portal', [
                'room_id' => $room->getId(),
                'source' => $source,
                'external_id' => $existing->getExternalId(),
            ]);
            return true;
        }

        if ($isCancelled) {
            return false;
        }

        try {
            $startImmutable = $event->DTSTART?->getDateTime();
            $endImmutable = $event->DTEND?->getDateTime();
        } catch (\Exception $e) {
            $this->logger->error('Failed to parse event dates for existing booking', [
                'uid' => $existing->getExternalId(),
                'error' => $e->getMessage(),
            ]);
            return false;
        }

        if (!$startImmutable || !$endImmutable) {
            return false;
        }

        $startDate = \DateTime::createFromInterface($startImmutable);
        $endDate = \DateTime::createFromInterface($endImmutable);

        $datesChanged = $existing->getStartDate()->format('Y-m-d') !== $startDate->format('Y-m-d')
            || $existing->getEndDate()->format('Y-m-d') !== $endDate->format('Y-m-d');

        if (!$datesChanged) {
            return false;
        }

        $this->warnOnConflict($room, $startDate, $endDate, $existing, (string) ($existing->getExternalId() ?? ''), $source);

        $existing->setStartDate($startDate);
        $existing->setEndDate($endDate);

        $this->logger->info('External booking rescheduled on portal', [
            'room_id' => $room->getId(),
            'source' => $source,
            'external_id' => $existing->getExternalId(),
            'new_start' => $startDate->format('Y-m-d'),
            'new_end' => $endDate->format('Y-m-d'),
        ]);

        return true;
    }

    /**
     * Aktive External-Buchungen des Kanals, die nicht mehr im Feed stehen,
     * stornieren – sonst bleiben verschwundene Portal-Termine dauerhaft
     * gesperrt. Vergangene Buchungen bleiben für die Historie unangetastet.
     *
     * @param array<string, VEvent> $feedUids
     */
    private function releaseVanishedBookings(Room $room, string $source, array $feedUids): bool
    {
        $now = new \DateTimeImmutable();
        $released = false;

        foreach ($this->bookingRepository->findActiveExternalForRoom($room, $source, $now) as $booking) {
            $uid = (string) ($booking->getExternalId() ?? '');
            if ($uid === '' || isset($feedUids[$uid])) {
                continue;
            }

            // Vergangene Buchungen bleiben für die Historie unangetastet
            if ($booking->getEndDate() <= $now) {
                continue;
            }

            $booking->setStatus(BookingStatus::CANCELLED->value);
            $released = true;
            $this->logger->warning('External booking vanished from portal calendar, released', [
                'room_id' => $room->getId(),
                'source' => $source,
                'external_id' => $uid,
                'start' => $booking->getStartDate()->format('Y-m-d'),
                'end' => $booking->getEndDate()->format('Y-m-d'),
            ]);
        }

        return $released;
    }

    /**
     * Überlappende aktive Buchungen erkennen und als Konflikt warnen:
     * Der Import blockiert die Termine trotzdem (echte Portal-Buchung),
     * aber der Konflikt darf nicht unbemerkt bleiben.
     */
    private function warnOnConflict(
        Room $room,
        \DateTimeInterface $startDate,
        \DateTimeInterface $endDate,
        ?Booking $booking,
        string $uid,
        string $source
    ): void {
        $roomId = $room->getId();
        if ($roomId === null) {
            return;
        }

        $conflicts = $this->bookingRepository->findConflicts(
            $roomId->toRfc4122(),
            $startDate,
            $endDate
        );

        $conflicts = array_values(array_filter(
            $conflicts,
            static fn (Booking $other) => $booking === null || $other->getId()?->equals($booking->getId()) !== true
        ));

        if ($conflicts === []) {
            return;
        }

        $this->logger->warning('External booking overlaps existing bookings', [
            'room_id' => $room->getId(),
            'source' => $source,
            'external_id' => $uid,
            'start' => $startDate->format('Y-m-d'),
            'end' => $endDate->format('Y-m-d'),
            'conflicting_booking_ids' => array_map(
                static fn (Booking $other) => $other->getId()?->toRfc4122(),
                $conflicts
            ),
        ]);
    }

    private function extractGuestName(string $summary): ?string
    {
        if (preg_match('/(?:reserved for|reservation):\s*(.+)/i', $summary, $matches)) {
            return trim($matches[1]);
        }

        return null;
    }

    /**
     * Prüft anhand eines externen iCal-Feeds, ob der Zeitraum frei ist.
     *
     * Wirft bei Abruf- oder Parse-Fehlern eine Exception, damit die Aufrufer
     * (BookingService, AvailabilityService) die konfigurierte
     * BOOKING_FAIL_STRATEGY (closed/open) anwenden können.
     *
     * @throws \Exception bei Timeout, HTTP-Fehler oder Parse-Fehler
     */
    public function checkAvailability(string $icalUrl, \DateTimeInterface $startDate, \DateTimeInterface $endDate): bool
    {
        $events = $this->fetchAndParseICal($icalUrl);

        foreach ($events as $event) {
            if (strtoupper((string) ($event->STATUS ?? '')) === 'CANCELLED') {
                continue;
            }

            $eventStart = $event->DTSTART?->getDateTime();
            $eventEnd = $event->DTEND?->getDateTime();

            if (!$eventStart || !$eventEnd) {
                continue;
            }

            if ($startDate < $eventEnd && $endDate > $eventStart) {
                $this->logger->info('ICal-Konflikt gefunden', [
                    'ical_url' => $icalUrl,
                    'conflict_start' => $eventStart->format('Y-m-d'),
                    'conflict_end' => $eventEnd->format('Y-m-d'),
                ]);

                return false;
            }
        }

        return true;
    }
}
