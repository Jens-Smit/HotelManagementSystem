<?php
declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Booking;
use App\Entity\Room;
use App\Repository\BookingRepository;
use App\Service\ICalExportService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ICalExportServiceTest extends TestCase
{
    private BookingRepository&MockObject $repository;
    private ICalExportService $service;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(BookingRepository::class);
        $this->service = new ICalExportService($this->repository);
    }

    public function testExportContainsBookingsAsAllDayEvents(): void
    {
        $room = $this->room();
        $booking = $this->booking($room, '2031-07-01', '2031-07-05', 'confirmed');
        $this->repository->method('findForRoomTouchingRange')->willReturn([$booking]);

        $content = $this->service->buildCalendar($room);

        $this->assertStringContainsString("BEGIN:VCALENDAR\r\n", $content);
        $this->assertStringContainsString("VERSION:2.0\r\n", $content);
        $this->assertStringContainsString("UID:{$booking->getId()?->toRfc4122()}@hms\r\n", $content);
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20310701\r\n", $content);
        $this->assertStringContainsString("DTEND;VALUE=DATE:20310705\r\n", $content);
        $this->assertStringContainsString("STATUS:CONFIRMED\r\n", $content);
        $this->assertSame("Reserved", $this->summaryOf($content));
    }

    public function testExportNeverContainsGuestData(): void
    {
        $room = $this->room();
        $booking = $this->booking($room, '2031-07-01', '2031-07-05', 'confirmed');
        $this->repository->method('findForRoomTouchingRange')->willReturn([$booking]);

        $content = $this->service->buildCalendar($room);

        $this->assertStringNotContainsString('Sehr Privater Gast', $content);
        $this->assertStringNotContainsString('gast@example.com', $content);
    }

    public function testBlockedBookingIsExportedAsBlocked(): void
    {
        $room = $this->room();
        $this->repository->method('findForRoomTouchingRange')
            ->willReturn([$this->booking($room, '2031-07-01', '2031-07-03', 'blocked')]);

        $content = $this->service->buildCalendar($room);

        $this->assertSame('Blockiert', $this->summaryOf($content));
        $this->assertStringContainsString('STATUS:CONFIRMED', $content);
    }

    public function testCancelledBookingIsExportedAsCancelled(): void
    {
        $room = $this->room();
        $this->repository->method('findForRoomTouchingRange')
            ->willReturn([$this->booking($room, '2031-07-01', '2031-07-03', 'cancelled')]);

        $content = $this->service->buildCalendar($room);

        $this->assertStringContainsString("STATUS:CANCELLED\r\n", $content);
    }

    public function testEmptyCalendarExportsHeaderOnly(): void
    {
        $this->repository->method('findForRoomTouchingRange')->willReturn([]);

        $content = $this->service->buildCalendar($this->room());

        $this->assertStringNotContainsString('BEGIN:VEVENT', $content);
        $this->assertStringContainsString('X-WR-CALNAME:Belegung Wohnung\; mit Komma', $content);
    }

    private function summaryOf(string $content): ?string
    {
        if (preg_match('/\r\nSUMMARY:(.+)\r\n/', $content, $matches)) {
            return $matches[1];
        }

        return null;
    }

    private function room(): Room
    {
        $room = new Room();
        $room->setName('Wohnung; mit Komma');
        $room->setSlug('wohnung-mit-komma-' . uniqid());
        $room->setCapacity(4);
        $room->setBasePrice('100.00');
        $room->setIsActive(true);

        return $room;
    }

    private function booking(Room $room, string $start, string $end, string $status): Booking
    {
        $booking = new Booking();
        $booking->setRoom($room);
        $booking->setStartDate(new \DateTime($start));
        $booking->setEndDate(new \DateTime($end));
        $booking->setGuestName('Sehr Privater Gast');
        $booking->setGuestEmail('gast@example.com');
        $booking->setTotalPrice('400.00');
        $booking->setSource('website');
        $booking->setStatus($status);
        $booking->setBookingHash(bin2hex(random_bytes(16)));

        $id = \Symfony\Component\Uid\Uuid::v4();
        $reflection = new \ReflectionProperty(Booking::class, 'id');
        $reflection->setAccessible(true);
        $reflection->setValue($booking, $id);

        return $booking;
    }
}
