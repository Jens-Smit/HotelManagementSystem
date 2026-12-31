<?php

namespace App\Repository;

use App\Entity\AdminInvitation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AdminInvitation>
 */
class AdminInvitationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AdminInvitation::class);
    }

    public function findUsableByToken(string $token): ?AdminInvitation
    {
        $invitation = $this->findOneBy(['tokenHash' => hash('sha256', $token)]);

        if ($invitation === null || !$invitation->isUsable()) {
            return null;
        }

        return $invitation;
    }

    /**
     * Löscht abgelaufene und bereits genutzte Einladungen.
     * Gibt die Anzahl gelöschter Zeilen zurück.
     */
    public function deleteExpired(\DateTimeInterface $now): int
    {
        $query = $this->getEntityManager()->createQuery(
            'DELETE FROM App\\Entity\\AdminInvitation i '
            . 'WHERE i.expiresAt <= :now OR i.usedAt IS NOT NULL'
        )->setParameter('now', $now);

        return (int) $query->execute();
    }

    public function save(AdminInvitation $invitation, bool $flush = false): void
    {
        $this->getEntityManager()->persist($invitation);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(AdminInvitation $invitation, bool $flush = false): void
    {
        $this->getEntityManager()->remove($invitation);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
