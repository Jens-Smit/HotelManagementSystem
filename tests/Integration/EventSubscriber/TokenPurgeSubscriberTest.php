<?php
declare(strict_types=1);

namespace App\Tests\Integration\EventSubscriber;

use App\Entity\GuestAccessToken;
use App\EventSubscriber\TokenPurgeSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;

/**
 * Token-Bereinigung ohne Cron-Job: einmal täglich nach einer HTTP-Antwort
 * (kernel.terminate), analog zur Anzahlungs-Verarbeitung.
 */
class TokenPurgeSubscriberTest extends WebTestCase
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

    public function testPurgesExpiredTokensAfterRequest(): void
    {
        $expiredToken = new GuestAccessToken();
        $expiredToken->setGuestEmail('gast@example.com');
        $expiredToken->setTokenHash(hash('sha256', 'expired'));
        $expiredToken->setExpiresAt(new \DateTimeImmutable('-1 minute'));
        $this->entityManager->persist($expiredToken);

        $validToken = new GuestAccessToken();
        $validToken->setGuestEmail('gast2@example.com');
        $validToken->setTokenHash(hash('sha256', 'valid'));
        $validToken->setExpiresAt(new \DateTimeImmutable('+10 minutes'));
        $this->entityManager->persist($validToken);

        $this->entityManager->flush();

        $subscriber = $this->createSubscriber();
        $subscriber->onKernelTerminate($this->terminateEvent('/'));

        $guestTokenRepo = $this->entityManager->getRepository(GuestAccessToken::class);
        $this->assertNull($guestTokenRepo->findOneBy(['tokenHash' => hash('sha256', 'expired')]), 'Abgelaufener Gäste-Token muss gelöscht sein');
        $this->assertNotNull($guestTokenRepo->findOneBy(['tokenHash' => hash('sha256', 'valid')]), 'Gültiger Gäste-Token muss bleiben');
    }

    public function testSecondRunWithinThrottleIntervalIsSkipped(): void
    {
        $expiredToken = new GuestAccessToken();
        $expiredToken->setGuestEmail('gast@example.com');
        $expiredToken->setTokenHash(hash('sha256', 'expired'));
        $expiredToken->setExpiresAt(new \DateTimeImmutable('-1 minute'));
        $this->entityManager->persist($expiredToken);
        $this->entityManager->flush();

        $subscriber = $this->createSubscriber();
        $subscriber->onKernelTerminate($this->terminateEvent('/'));

        $this->assertNull(
            $this->entityManager->getRepository(GuestAccessToken::class)
                ->findOneBy(['tokenHash' => hash('sha256', 'expired')])
        );

        $second = new GuestAccessToken();
        $second->setGuestEmail('gast3@example.com');
        $second->setTokenHash(hash('sha256', 'expired-2'));
        $second->setExpiresAt(new \DateTimeImmutable('-1 minute'));
        $this->entityManager->persist($second);
        $this->entityManager->flush();

        $subscriber->onKernelTerminate($this->terminateEvent('/'));

        $this->assertNotNull(
            $this->entityManager->getRepository(GuestAccessToken::class)
                ->findOneBy(['tokenHash' => hash('sha256', 'expired-2')]),
            'Innerhalb von 24 Stunden darf kein zweiter Lauf starten'
        );
    }

    public function testSubRequestsAreIgnored(): void
    {
        $expiredToken = new GuestAccessToken();
        $expiredToken->setGuestEmail('gast@example.com');
        $expiredToken->setTokenHash(hash('sha256', 'expired'));
        $expiredToken->setExpiresAt(new \DateTimeImmutable('-1 minute'));
        $this->entityManager->persist($expiredToken);
        $this->entityManager->flush();

        $subscriber = $this->createSubscriber();
        $subscriber->onKernelTerminate($this->terminateEvent('/_profiler/open'));

        $this->assertNotNull(
            $this->entityManager->getRepository(GuestAccessToken::class)
                ->findOneBy(['tokenHash' => hash('sha256', 'expired')])
        );
    }

    private function terminateEvent(string $path): TerminateEvent
    {
        $kernel = static::createKernel();
        $request = Request::create($path);

        return new TerminateEvent($kernel, $request, new Response());
    }

    private function createSubscriber(): TokenPurgeSubscriber
    {
        $cacheDir = sys_get_temp_dir() . '/token-purge-test-' . uniqid();
        @mkdir($cacheDir);

        return new TokenPurgeSubscriber(
            static::getContainer()->get(\App\Service\TokenPurgeService::class),
            new NullLogger(),
            $cacheDir,
        );
    }
}
