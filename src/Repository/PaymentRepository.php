<?php

namespace App\Repository;

use App\Entity\Booking;
use App\Entity\Payment;
use App\Enum\PaymentType;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Payment>
 */
class PaymentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Payment::class);
    }

    public function findOneByBookingAndType(Booking $booking, PaymentType $type): ?Payment
    {
        return $this->findOneBy([
            'booking' => $booking,
            'type' => $type->value,
        ]);
    }

    /**
     * @return Payment[]
     */
    public function findLatest(int $limit = 200): array
    {
        return $this->findBy([], ['createdAt' => 'DESC'], $limit);
    }

    public function save(Payment $payment): void
    {
        $this->getEntityManager()->persist($payment);
        $this->getEntityManager()->flush();
    }
}
