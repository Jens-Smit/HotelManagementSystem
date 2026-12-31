<?php
declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Booking;
use App\Entity\Room;
use App\Service\BookingService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\OptimisticLockException;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Nachweis der unteren Schichten des Doppelbuchungsschutzes:
 * 1. Konfliktprüfung mit pessimistischem Locking im BookingService (Schicht 5)
 * 2. Optimistic Locking (Schicht 3)
 */
class OverbookingProtectionTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        static::bootKernel();
        $this->entityManager = static::getContainer()->get('doctrine')->getManager();

        $schemaTool = new SchemaTool($this->entityManager);
        $metadatas = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadatas);
        $schemaTool->createSchema($metadatas);
    }

    public function testServiceConflictCheckBlocksDuplicateBooking(): void
    {
        $room = $this->createTestRoom();

        /** @var BookingService $bookingService */
        $bookingService = static::getContainer()->get(BookingService::class);

        $first = $bookingService->createManualBooking($room, new \DateTime('2030-09-01'), new \DateTime('2030-09-05'), 'Gast A', 'gast-a@example.com');
        $this->assertTrue($first['success']);

        // Identischer Zeitraum: Die Konfliktprüfung im BookingService
        // (in einer Transaktion mit pessimistischem Lock) muss das verhindern.
        $second = $bookingService->createManualBooking($room, new \DateTime('2030-09-01'), new \DateTime('2030-09-05'), 'Gast B', 'gast-b@example.com');

        $this->assertFalse($second['success']);
        $this->assertSame('INTERNAL_CONFLICT', $second['error']);
    }

    public function testCancelledBookingAllowsNewConfirmedBookingForSameDates(): void
    {
        $room = $this->createTestRoom();

        $this->persistBooking($room, '2030-09-01', '2030-09-05', 'hash-a', 'cancelled');
        $this->entityManager->flush();

        // Gleiche Daten, aber ein anderer Status: muss erlaubt sein,
        // sonst könnte ein stornierter Zeitraum nie neu gebucht werden.
        $this->persistBooking($room, '2030-09-01', '2030-09-05', 'hash-b', 'confirmed');
        $this->entityManager->flush();

        $this->addToAssertionCount(1);
    }

    public function testDifferentDateRangesDoNotCollide(): void
    {
        $room = $this->createTestRoom();

        $this->persistBooking($room, '2030-09-01', '2030-09-05', 'hash-a');
        // Überlappende, aber nicht identische Zeiträume sind auf DB-Ebene erlaubt;
        // die Ablehnung übernimmt findConflicts im BookingService.
        $this->persistBooking($room, '2030-09-03', '2030-09-07', 'hash-b');
        $this->entityManager->flush();

        $this->addToAssertionCount(1);
    }

    public function testOptimisticLockingPreventsLostUpdate(): void
    {
        $room = $this->createTestRoom();
        $this->persistBooking($room, '2030-09-01', '2030-09-05', 'hash-a');
        $this->entityManager->flush();

        $bookingId = $this->entityManager->getRepository(Booking::class)
            ->findOneBy(['bookingHash' => 'hash-a'])
            ->getId();

        $this->entityManager->clear();

        $booking = $this->entityManager->find(Booking::class, $bookingId);

        // Parallel laufende Änderung erhöht die Version in der Datenbank,
        // während unser Objekt noch die veraltete Version hält.
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE bookings SET guest_name = ?, version = version + 1 WHERE id = ?',
            ['Schriftsteller A', $bookingId->toBinary()]
        );

        $booking->setGuestName('Schriftsteller B');

        try {
            $this->entityManager->flush();
            $this->fail('Der Optimistic Lock hätte das verlorene Update verhindern müssen');
        } catch (OptimisticLockException $e) {
            $this->addToAssertionCount(1);
        }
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
        $room->setName('Schutzzimmer');
        $room->setSlug('schutzzimmer-' . uniqid());
        $room->setCapacity(2);
        $room->setBasePrice("100.00");
        $room->setIsActive(true);

        $this->entityManager->persist($room);
        $this->entityManager->flush();

        return $room;
    }

    private function persistBooking(Room $room, string $start, string $end, string $hash, string $status = 'confirmed'): Booking
    {
        $booking = new Booking();
        $booking->setRoom($room);
        $booking->setStartDate(new \DateTime($start));
        $booking->setEndDate(new \DateTime($end));
        $booking->setGuestName('Gast');
        $booking->setGuestEmail('gast@example.com');
        $booking->setTotalPrice('400.00');
        $booking->setSource('website');
        $booking->setStatus($status);
        $booking->setBookingHash($hash);

        $this->entityManager->persist($booking);

        return $booking;
    }
}
