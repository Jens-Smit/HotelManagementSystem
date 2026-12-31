<?php

namespace App\Repository;

use App\Entity\Room;
use App\Entity\RoomService;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RoomService>
 */
class RoomServiceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RoomService::class);
    }

    /**
     * @return RoomService[] Zuweisungen des Raums, sortiert nach Service-Name
     */
    public function findForRoom(Room $room): array
    {
        return $this->createQueryBuilder('rs')
            ->join('rs.service', 's')
            ->andWhere('rs.room = :room')
            ->orderBy('s.name', 'ASC')
            ->setParameter('room', $room->getId(), 'uuid')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return RoomService[] Zuweisungen des Raums mit aktiven Services
     */
    public function findActiveForRoom(Room $room): array
    {
        return $this->createQueryBuilder('rs')
            ->join('rs.service', 's')
            ->andWhere('rs.room = :room')
            ->andWhere('s.isActive = true')
            ->orderBy('s.name', 'ASC')
            ->setParameter('room', $room->getId(), 'uuid')
            ->getQuery()
            ->getResult();
    }
}
