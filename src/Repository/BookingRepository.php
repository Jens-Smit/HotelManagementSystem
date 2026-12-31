<?php

namespace App\Repository;

use App\Entity\Booking;
use App\Enum\BookingStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Booking>
 */
class BookingRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Booking::class);
    }

    /**
     * Find bookings that conflict with given date range
     * @return Booking[]
     */
    public function findConflicts(
        string $roomId,
        \DateTimeInterface $start,
        \DateTimeInterface $end
    ): array {
        return $this->createQueryBuilder('b')
            ->where('b.room = :roomId')
            ->andWhere('b.status != :cancelled')
            ->andWhere('b.startDate < :end')
            ->andWhere('b.endDate > :start')
            ->setParameter('roomId', Uuid::fromString($roomId), 'uuid')
            ->setParameter('cancelled', BookingStatus::CANCELLED->value)
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getResult();
    }

    /**
     * Aktive (nicht stornierte) External-Buchungen eines Kanals für einen
     * Raum, deren Ende in der Zukunft liegt. Basis für die Erkennung von
     * Umbuchungen und aus dem Portal-Kalender verschwundenen Buchungen.
     *
     * @return Booking[]
     */
    public function findActiveExternalForRoom(
        \App\Entity\Room $room,
        string $source,
        ?\DateTimeInterface $now = null
    ): array {
        $now ??= new \DateTimeImmutable();

        return $this->createQueryBuilder('b')
            ->andWhere('b.room = :room')
            ->andWhere('b.source = :source')
            ->andWhere('b.externalId IS NOT NULL')
            ->andWhere('b.status != :cancelled')
            ->andWhere('b.endDate > :now')
            ->setParameter('room', $room->getId(), 'uuid')
            ->setParameter('source', $source)
            ->setParameter('cancelled', BookingStatus::CANCELLED->value)
            ->setParameter('now', $now->format('Y-m-d H:i:s'))
            ->getQuery()
            ->getResult();
    }

    /**
     * Find bookings by hash
     * @return Booking|null
     */
    public function findByHash(string $hash): ?Booking
    {
        return $this->findOneBy(['bookingHash' => $hash]);
    }

    /**
     * Alle Buchungen, die den Zeitraum berühren (inklusive grenzender Buchungen)
     * @return Booking[]
     */
    public function findTouchingRange(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.status != :cancelled')
            ->andWhere('b.startDate <= :to')
            ->andWhere('b.endDate >= :from')
            ->setParameter('cancelled', BookingStatus::CANCELLED->value)
            ->setParameter('from', $from->format('Y-m-d'))
            ->setParameter('to', $to->format('Y-m-d'))
            ->orderBy('b.startDate', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Alle Buchungen einer Wohnung, die den Zeitraum berühren –
     * inklusive stornierter, damit der iCal-Export belegte Zeiten
     * bei den Portalen wieder freigeben kann.
     *
     * @return Booking[]
     */
    public function findForRoomTouchingRange(\App\Entity\Room $room, \DateTimeInterface $from, \DateTimeInterface $to): array
    {
        return $this->createQueryBuilder('b')
            ->andWhere('b.room = :room')
            ->andWhere('b.startDate <= :to')
            ->andWhere('b.endDate >= :from')
            ->setParameter('room', $room->getId(), 'uuid')
            ->setParameter('from', $from->format('Y-m-d'))
            ->setParameter('to', $to->format('Y-m-d'))
            ->orderBy('b.startDate', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Aktive Buchungen eines Gastes: anstehend oder laufend
     * (Ende nicht vorbei, Status nicht storniert/blockiert).
     *
     * @return Booking[]
     */
    public function findActiveByGuestEmail(string $guestEmail, ?\DateTimeInterface $today = null): array
    {
        $today ??= new \DateTimeImmutable('today');

        return $this->createQueryBuilder('b')
            ->andWhere('b.guestEmail = :email')
            ->andWhere('b.status IN (:activeStatuses)')
            ->andWhere('b.endDate >= :today')
            ->setParameter('email', $guestEmail)
            ->setParameter('activeStatuses', [
                BookingStatus::PENDING->value,
                BookingStatus::CONFIRMED->value,
                BookingStatus::WAIT_FOR_PAY->value,
            ])
            ->setParameter('today', $today->format('Y-m-d'))
            ->orderBy('b.startDate', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Save booking
     */
    public function save(Booking $booking, bool $flush = false): void
    {
        $this->getEntityManager()->persist($booking);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}