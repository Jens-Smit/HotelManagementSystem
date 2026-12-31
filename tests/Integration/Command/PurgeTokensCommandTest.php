<?php
declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\AdminInvitation;
use App\Entity\GuestAccessToken;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Bereinigung abgelaufener guest_access_tokens und admin_invitations
 * über app:purge-tokens.
 */
class PurgeTokensCommandTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();

        $entityManager = $this->client->getContainer()->get('doctrine')->getManager();
        $schemaTool = new SchemaTool($entityManager);
        $metadatas = $entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadatas);
        $schemaTool->createSchema($metadatas);
    }

    public function testPurgeRemovesExpiredGuestTokensAndUsedInvitations(): void
    {
        $em = $this->client->getContainer()->get('doctrine')->getManager();

        $expiredToken = new GuestAccessToken();
        $expiredToken->setGuestEmail('gast@example.com');
        $expiredToken->setTokenHash(hash('sha256', 'expired'));
        $expiredToken->setExpiresAt(new \DateTimeImmutable('-1 minute'));
        $em->persist($expiredToken);

        $validToken = new GuestAccessToken();
        $validToken->setGuestEmail('gast2@example.com');
        $validToken->setTokenHash(hash('sha256', 'valid'));
        $validToken->setExpiresAt(new \DateTimeImmutable('+10 minutes'));
        $em->persist($validToken);

        $usedInvitation = new AdminInvitation();
        $usedInvitation->setEmail('admin@example.com');
        $usedInvitation->setTokenHash(hash('sha256', 'used'));
        $usedInvitation->setExpiresAt(new \DateTimeImmutable('+5 days'));
        $usedInvitation->setUsedAt(new \DateTimeImmutable('-1 hour'));
        $em->persist($usedInvitation);

        $openInvitation = new AdminInvitation();
        $openInvitation->setEmail('admin2@example.com');
        $openInvitation->setTokenHash(hash('sha256', 'open'));
        $openInvitation->setExpiresAt(new \DateTimeImmutable('+5 days'));
        $em->persist($openInvitation);

        $em->flush();

        $tester = $this->createCommandTester();
        $tester->execute([]);
        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

        $guestTokenRepo = $em->getRepository(GuestAccessToken::class);
        $invitationRepo = $em->getRepository(AdminInvitation::class);

        $this->assertNull($guestTokenRepo->findOneBy(['tokenHash' => hash('sha256', 'expired')]), 'Abgelaufener Gäste-Token muss gelöscht sein');
        $this->assertNotNull($guestTokenRepo->findOneBy(['tokenHash' => hash('sha256', 'valid')]), 'Gültiger Gäste-Token muss bleiben');

        $this->assertNull($invitationRepo->findOneBy(['tokenHash' => hash('sha256', 'used')]), 'Verbrauchte Einladung muss gelöscht sein');
        $this->assertNotNull($invitationRepo->findOneBy(['tokenHash' => hash('sha256', 'open')]), 'Offene Einladung muss bleiben');
    }

    private function createCommandTester(): CommandTester
    {
        $kernel = $this->client->getKernel();
        $application = new Application($kernel);
        $command = $application->find('app:purge-tokens');

        return new CommandTester($command);
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
        parent::tearDown();
    }
}
