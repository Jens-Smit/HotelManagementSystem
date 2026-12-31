<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\Booking;
use App\Entity\Room;
use App\Enum\BookingStatus;
use App\Repository\BookingRepository;

/**
 * iCal-Export der Belegung einer Wohnung für Vertriebskanäle
 * (Vrbo/HomeAway, Google) und Channel-Manager.
 *
 * Semantik: DTSTART = Anreisetag, DTEND = Abreisetag (exklusiv),
 * gemäß RFC 5545 All-Day-Konvention – identisch zur Portal-Buchungslogik.
 * Stornierte Buchungen werden mit STATUS:CANCELLED exportiert, damit
 * Kanäle zuvor importierte Belegungen wieder freigeben.
 * Gastdaten werden niemals exportiert (SUMMARY anonymisiert).
 */
class ICalExportService
{
    private const FEED_PAST_DAYS = '-30 days';
    private const FEED_FUTURE = '+2 years';

    public function __construct(
        private readonly BookingRepository $bookingRepository,
    ) {}

    public function buildCalendar(Room $room): string
    {
        $now = new \DateTimeImmutable('today');
        $from = $now->modify(self::FEED_PAST_DAYS);
        $to = $now->modify(self::FEED_FUTURE);

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//HotelManagementSystem//Kalender-Export//EN',
            'CALSCALE:GREGORIAN',
            'X-WR-CALNAME:Belegung ' . $this->escapeText($room->getName()),
            'X-WR-TIMEZONE:UTC',
            'X-PUBLISHED-TTL:P1H',
        ];

        foreach ($this->bookingRepository->findForRoomTouchingRange($room, $from, $to) as $booking) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . $booking->getId()?->toRfc4122() . '@hms';
            $lines[] = 'DTSTAMP:' . $booking->getCreatedAt()->format('Ymd\THis\Z');
            $lines[] = 'DTSTART;VALUE=DATE:' . $booking->getStartDate()->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:' . $booking->getEndDate()->format('Ymd');
            $lines[] = 'SUMMARY:' . $this->escapeText($this->summaryFor($booking));
            $lines[] = 'STATUS:' . ($booking->getStatus() === BookingStatus::CANCELLED->value ? 'CANCELLED' : 'CONFIRMED');
            $lines[] = 'TRANSP:OPAQUE';
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", $lines) . "\r\n";
    }

    private function summaryFor(Booking $booking): string
    {
        return $booking->getStatus() === BookingStatus::BLOCKED->value ? 'Blockiert' : 'Reserved';
    }

    /**
     * RFC-5545-Escaping für TEXT-Werte.
     */
    private function escapeText(string $value): string
    {
        return str_replace(
            ['\\', ';', ',', "\n"],
            ['\\\\', '\\;', '\\,', '\\n'],
            $value
        );
    }
}
