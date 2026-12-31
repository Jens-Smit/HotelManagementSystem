<?php

namespace App\Repository;

use App\Entity\Service;
use App\Entity\ServiceSeasonPrice;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ServiceSeasonPrice>
 */
class ServiceSeasonPriceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ServiceSeasonPrice::class);
    }

    /**
     * @return ServiceSeasonPrice[] Saison-Preis-Overrides eines Services
     */
    public function findForService(Service $service): array
    {
        return $this->createQueryBuilder('o')
            ->join('o.seasonPrice', 'sp')
            ->andWhere('o.service = :service')
            ->orderBy('sp.startDate', 'ASC')
            ->setParameter('service', $service->getId(), 'uuid')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return ServiceSeasonPrice[] Overrides mehrerer Services, sortiert nach Saison-Start
     */
    public function findForServices(array $services): array
    {
        if ($services === []) {
            return [];
        }

        return $this->createQueryBuilder('o')
            ->join('o.seasonPrice', 'sp')
            ->andWhere('o.service IN (:services)')
            ->orderBy('sp.startDate', 'ASC')
            ->setParameter('services', $services)
            ->getQuery()
            ->getResult();
    }
}
