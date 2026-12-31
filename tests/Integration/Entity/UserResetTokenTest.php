<?php
declare(strict_types=1);

namespace App\Tests\Integration\Entity;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Der Reset-Token-Validierung darf nur auf dem persistierten Hash beruhen:
 * das transiente Klartext-Feld steht nach einem Neuladen aus der DB nicht
 * mehr zur Verfügung.
 */
class UserResetTokenTest extends WebTestCase
{
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $client = static::createClient();
        $this->entityManager = $client->getContainer()->get('doctrine')->getManager();

        $schemaTool = new SchemaTool($this->entityManager);
        $metadatas = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadatas);
        $schemaTool->createSchema($metadatas);
    }

    public function testIsResetTokenValidAfterReloadFromDatabase(): void
    {
        $user = new User();
        $user->setEmail('reset-reload@example.com');
        $user->setPassword('hashedpassword');
        $user->setResetTokenPlain('secret-token', 3600);

        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->entityManager->clear();

        /** @var UserRepository $repository */
        $repository = $this->entityManager->getRepository(User::class);
        $reloaded = $repository->findOneBy(['resetTokenHash' => hash('sha256', 'secret-token')]);

        $this->assertNotNull($reloaded);
        $this->assertNull($reloaded->getResetToken(), 'Klartext-Token darf nach DB-Reload nicht verfügbar sein');
        $this->assertTrue($reloaded->isResetTokenValid());
        $this->assertTrue($reloaded->verifyResetToken('secret-token'));
        $this->assertFalse($reloaded->verifyResetToken('wrong-token'));
    }

    public function testIsResetTokenInvalidAfterReloadWhenExpired(): void
    {
        $user = new User();
        $user->setEmail('reset-expired@example.com');
        $user->setPassword('hashedpassword');
        $user->setResetTokenPlain('expired-token', 3600);
        $user->setResetTokenExpiresAt(new \DateTimeImmutable('-1 second'));

        $this->entityManager->persist($user);
        $this->entityManager->flush();
        $this->entityManager->clear();

        /** @var UserRepository $repository */
        $repository = $this->entityManager->getRepository(User::class);
        $reloaded = $repository->findOneBy(['resetTokenHash' => hash('sha256', 'expired-token')]);

        $this->assertNotNull($reloaded);
        $this->assertFalse($reloaded->isResetTokenValid());
        $this->assertFalse($reloaded->verifyResetToken('expired-token'));
    }

    public function testIsResetTokenInvalidWithoutToken(): void
    {
        $user = new User();
        $user->setEmail('reset-none@example.com');
        $user->setPassword('hashedpassword');

        $this->assertFalse($user->isResetTokenValid());
    }
}
