<?php
declare(strict_types=1);

namespace App\Tests\Integration\EventSubscriber;

use App\Entity\Room;
use App\EventSubscriber\CalendarSyncSubscriber;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * Kalender-Abgleich ohne Cron-Job: nach kernel.terminate (auch beim Abruf
 * des iCal-Exports) wird genau ein Zimmer – das am längsten nicht
 * abgeglichene – synchronisiert, höchstens alle 15 Minuten, mit Sperre
 * gegen Parallelläufe.
 */
class CalendarSyncSubscriberTest extends WebTestCase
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

    public function testSyncsLeastRecentlySyncedRoomAfterIcalExportRequest(): void
    {
        $recentlySynced = $this->createRoom('recently-synced');
        $recentlySynced->setIcalUrlBooking('https://portal.example.com/feed.ics');
        $recentlySynced->setLastSyncBooking(new \DateTime('-1 minute'));
        $this->entityManager->flush();
        $originalSyncAt = $recentlySynced->getLastSyncBooking();

        $stale = $this->createRoom('stale');
        $stale->setIcalUrlBooking('https://portal.example.com/feed.ics');
        $this->entityManager->flush();

        $subscriber = $this->createSubscriber();
        $subscriber->onKernelTerminate($this->terminateEvent('/ical/haus-am-see/token.ics'));

        $this->entityManager->refresh($recentlySynced);
        $this->entityManager->refresh($stale);

        $this->assertNotNull($stale->getLastSyncBooking(), 'Das am längsten nicht abgeglichene Zimmer muss synchronisiert werden');
        $this->assertSame(
            $originalSyncAt->getTimestamp(),
            $recentlySynced->getLastSyncBooking()->getTimestamp(),
            'Nur ein Zimmer pro Aufruf darf abgeglichen werden'
        );
    }

    public function testSecondRunWithinThrottleIntervalIsSkipped(): void
    {
        $room = $this->createRoom('throttled');
        $room->setIcalUrlBooking('https://portal.example.com/feed.ics');
        $this->entityManager->flush();

        $subscriber = $this->createSubscriber();
        $subscriber->onKernelTerminate($this->terminateEvent('/'));

        $this->entityManager->refresh($room);
        $this->assertNotNull($room->getLastSyncBooking());

        $room2 = $this->createRoom('throttled-2');
        $room2->setIcalUrlBooking('https://portal.example.com/feed.ics');
        $this->entityManager->flush();

        $subscriber->onKernelTerminate($this->terminateEvent('/'));

        $this->entityManager->refresh($room2);
        $this->assertNull($room2->getLastSyncBooking(), 'Innerhalb von 15 Minuten darf kein zweiter Lauf starten');
    }

    public function testRunIsSkippedWhenAnotherRunHoldsTheLock(): void
    {
        $room = $this->createRoom('locked');
        $room->setIcalUrlBooking('https://portal.example.com/feed.ics');
        $this->entityManager->flush();

        $lockFactory = static::getContainer()->get('lock.default.factory');
        \assert($lockFactory instanceof LockFactory);

        $lock = $lockFactory->createLock('calendar-sync-subscriber', 900);
        $this->assertTrue($lock->acquire());

        try {
            $subscriber = $this->createSubscriber();
            $subscriber->onKernelTerminate($this->terminateEvent('/'));
        } finally {
            $lock->release();
        }

        $this->entityManager->refresh($room);
        $this->assertNull($room->getLastSyncBooking(), 'Bei gehaltener Sperre darf kein Parallellauf synchronisieren');
    }

    public function testSubRequestsAndProfilerAreIgnored(): void
    {
        $room = $this->createRoom('ignored');
        $room->setIcalUrlBooking('https://portal.example.com/feed.ics');
        $this->entityManager->flush();

        $subscriber = $this->createSubscriber();
        $subscriber->onKernelTerminate($this->terminateEvent('/_profiler/open'));

        $this->entityManager->refresh($room);
        $this->assertNull($room->getLastSyncBooking());
    }

    private function terminateEvent(string $path): TerminateEvent
    {
        $kernel = static::createKernel();
        $request = Request::create($path);

        return new TerminateEvent($kernel, $request, new Response());
    }

    private function createSubscriber(): CalendarSyncSubscriber
    {
        $container = static::getContainer();
        $cacheDir = sys_get_temp_dir() . '/calendar-sync-test-' . uniqid();
        @mkdir($cacheDir);

        /** @var LockFactory $lockFactory */
        $lockFactory = $container->get('lock.default.factory');

        return new CalendarSyncSubscriber(
            $container->get(\App\Repository\RoomRepository::class),
            $container->get(\App\Service\ICalSyncService::class),
            $container->get('doctrine')->getManager(),
            $lockFactory,
            new NullLogger(),
            $cacheDir,
        );
    }

    private function createRoom(string $name): Room
    {
        $room = new Room();
        $room->setName($name);
        $room->setSlug($name . '-' . substr(bin2hex(random_bytes(4)), 0, 8));
        $room->setCapacity(4);
        $room->setBasePrice('100.00');
        $room->setIsActive(true);
        $this->entityManager->persist($room);
        $this->entityManager->flush();

        return $room;
    }
}
