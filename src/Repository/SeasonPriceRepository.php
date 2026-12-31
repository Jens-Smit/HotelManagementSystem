<?php

namespace App\Repository;

use App\Entity\Room;
use App\Entity\SeasonPrice;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<SeasonPrice>
 */
class SeasonPriceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SeasonPrice::class);
    }

    /**
     * @return SeasonPrice[]
     */
    public function findOverlapping(Room $room, \DateTimeInterface $startDate, \DateTimeInterface $endDate, ?SeasonPrice $ignore = null): array
    {
        $qb = $this->createQueryBuilder('s')
            ->andWhere('s.room = :room')
            ->andWhere('s.startDate <= :end')
            ->andWhere('s.endDate >= :start')
            ->setParameter('room', $room->getId(), 'uuid')
            ->setParameter('start', $startDate->format('Y-m-d'))
            ->setParameter('end', $endDate->format('Y-m-d'));

        if ($ignore !== null && $ignore->getId() !== null) {
            $qb->andWhere('s.id != :ignore')
                ->setParameter('ignore', $ignore->getId());
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * @return SeasonPrice[] Saisonzeiten des Raums, sortiert nach Startdatum
     */
    public function findOrderedByDate(Room $room): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.room = :room')
            ->orderBy('s.startDate', 'ASC')
            ->setParameter('room', $room->getId(), 'uuid')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return SeasonPrice[] Alle Saisonzeiten, die den Zeitraum berühren
     */
    public function findForRange(Room $room, \DateTimeInterface $startDate, \DateTimeInterface $endDate): array
    {
        return $this->createQueryBuilder('s')
            ->andWhere('s.room = :room')
            ->andWhere('s.startDate <= :end')
            ->andWhere('s.endDate >= :start')
            ->setParameter('room', $room->getId(), 'uuid')
            ->setParameter('start', $startDate->format('Y-m-d'))
            ->setParameter('end', $endDate->format('Y-m-d'))
            ->orderBy('s.startDate', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
