<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Booking;
use App\Entity\Room;
use App\Service\CancellationPolicyService;
use App\Service\SettingsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CancellationPolicyServiceTest extends TestCase
{
    private SettingsService&MockObject $settingsService;

    protected function setUp(): void
    {
        $this->settingsService = $this->createMock(SettingsService::class);
    }

    private function service(): CancellationPolicyService
    {
        return new CancellationPolicyService($this->settingsService);
    }

    private function booking(string $startDate, string $totalPrice = '1000.00'): Booking
    {
        $room = new Room();

        $booking = new \ReflectionClass(Booking::class);
        $instance = $booking->newInstanceWithoutConstructor();

        $set = function (string $name, mixed $value) use ($instance) {
            $property = new \ReflectionProperty(Booking::class, $name);
            $property->setValue($instance, $value);
        };
        $set('room', $room);
        $set('startDate', new \DateTimeImmutable($startDate));
        $set('endDate', new \DateTimeImmutable($startDate . ' +5 days'));
        $set('guestName', 'Max Mustermann');
        $set('guestEmail', 'max@example.com');
        $set('totalPrice', $totalPrice);
        $set('status', 'confirmed');
        $set('source', 'web');
        $set('bookingHash', 'hash123');
        $set('createdAt', new \DateTimeImmutable());
        $set('updatedAt', new \DateTimeImmutable());

        return $instance;
    }

    public function testGetTiersParsesAndSortsPolicy(): void
    {
        $this->settingsService->method('get')->willReturn(
            '[{"daysBefore":14,"percent":50},{"daysBefore":30,"percent":30},{"daysBefore":0,"percent":100}]'
        );

        $tiers = $this->service()->getTiers();

        $this->assertSame([0, 14, 30], array_column($tiers, 'daysBefore'));
        $this->assertSame([100, 50, 30], array_column($tiers, 'percent'));
    }

    public function testGetTiersIgnoresInvalidEntries(): void
    {
        $this->settingsService->method('get')->willReturn(
            '[{"daysBefore":14,"percent":150},{"daysBefore":-1,"percent":10},{"daysBefore":7,"percent":80},"invalid"]'
        );

        $tiers = $this->service()->getTiers();

        $this->assertCount(1, $tiers);
        $this->assertSame(7, $tiers[0]['daysBefore']);
    }

    public function testCancellationIsFreeLongBeforeCheckIn(): void
    {
        $this->settingsService->method('get')->willReturn(
            '[{"daysBefore":30,"percent":30},{"daysBefore":14,"percent":50}]'
        );

        $booking = $this->booking('+60 days');
        $conditions = $this->service()->getConditions($booking, new \DateTimeImmutable('today'));

        $this->assertSame(0, $conditions['applicable']['percent']);
        $this->assertSame(0.0, $conditions['applicable']['fee']);
        $this->assertSame(
            (new \DateTimeImmutable('+60 days -15 days'))->format('Y-m-d'),
            $conditions['freeUntil']
        );
    }

    public function testApplicableTierIsSelectedByDaysUntilCheckIn(): void
    {
        $this->settingsService->method('get')->willReturn(
            '[{"daysBefore":30,"percent":30},{"daysBefore":14,"percent":50},{"daysBefore":7,"percent":80},{"daysBefore":0,"percent":100}]'
        );

        $booking = $this->booking('+10 days');
        $conditions = $this->service()->getConditions($booking, new \DateTimeImmutable('today'));

        $this->assertSame(50, $conditions['applicable']['percent']);
        $this->assertSame(500.0, $conditions['applicable']['fee']);
        $this->assertSame(10, $conditions['daysUntilCheckIn']);
    }

    public function testHighestTierAppliesOnArrivalDay(): void
    {
        $this->settingsService->method('get')->willReturn(
            '[{"daysBefore":7,"percent":80},{"daysBefore":0,"percent":100}]'
        );

        $booking = $this->booking('today');
        $conditions = $this->service()->getConditions($booking, new \DateTimeImmutable('today'));

        $this->assertSame(100, $conditions['applicable']['percent']);
        $this->assertSame(1000.0, $conditions['applicable']['fee']);
    }

    public function testTierWindowsContainConcretePeriods(): void
    {
        $this->settingsService->method('get')->willReturn(
            '[{"daysBefore":14,"percent":50},{"daysBefore":7,"percent":80}]'
        );

        $checkIn = '+30 days';
        $booking = $this->booking($checkIn);
        $conditions = $this->service()->getConditions($booking, new \DateTimeImmutable('today'));

        $this->assertCount(2, $conditions['tiers']);
        $this->assertSame(
            (new \DateTimeImmutable($checkIn . ' -7 days'))->format('Y-m-d'),
            $conditions['tiers'][0]['from']
        );
        $this->assertSame(
            (new \DateTimeImmutable($checkIn))->format('Y-m-d'),
            $conditions['tiers'][0]['to']
        );
        $this->assertSame(
            (new \DateTimeImmutable($checkIn . ' -14 days'))->format('Y-m-d'),
            $conditions['tiers'][1]['from']
        );
        $this->assertSame(
            (new \DateTimeImmutable($checkIn . ' -7 days'))->format('Y-m-d'),
            $conditions['tiers'][1]['to']
        );
    }

    public function testGetApplicablePercentReturnsCurrentFeePercent(): void
    {
        $this->settingsService->method('get')->willReturn('[{"daysBefore":30,"percent":30}]');

        $booking = $this->booking('+5 days');

        $this->assertSame(30, $this->service()->getApplicablePercent($booking, new \DateTimeImmutable('today')));
    }
}
