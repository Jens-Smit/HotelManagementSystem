<?php

namespace App\Repository;

use App\Entity\GuestAccessToken;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<GuestAccessToken>
 */
class GuestAccessTokenRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, GuestAccessToken::class);
    }

    public function findValidByToken(string $token): ?GuestAccessToken
    {
        $accessToken = $this->findOneBy(['tokenHash' => hash('sha256', $token)]);

        if ($accessToken === null || !$accessToken->isValid()) {
            return null;
        }

        return $accessToken;
    }

    /**
     * Löscht abgelaufene Tokens. Gibt die Anzahl gelöschter Zeilen zurück.
     */
    public function deleteExpired(\DateTimeInterface $now): int
    {
        $query = $this->getEntityManager()->createQuery(
            'DELETE FROM App\\Entity\\GuestAccessToken t WHERE t.expiresAt <= :now'
        )->setParameter('now', $now);

        return (int) $query->execute();
    }

    public function save(GuestAccessToken $accessToken, bool $flush = false): void
    {
        $this->getEntityManager()->persist($accessToken);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }
}
