<?php
declare(strict_types=1);

namespace App\Tests\Integration\EventSubscriber;

use App\Entity\Booking;
use App\Entity\Room;
use App\EventSubscriber\PaymentProcessingSubscriber;
use App\Service\PaymentService;
use App\Service\SettingsService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Ohne Cron-Job: Anzahlungs-Fälligkeiten werden nach HTTP-Requests
 * verarbeitet (gedrosselt auf einen Lauf pro Stunde).
 */
class PaymentProcessingSubscriberTest extends WebTestCase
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

    public function testOverdueDepositIsRemindedAfterRequest(): void
    {
        $booking = $this->createOverdueBooking();

        $subscriber = $this->createSubscriber();
        $subscriber->onKernelTerminate($this->terminateEvent('/'));

        $this->entityManager->refresh($booking);
        $this->assertNotNull($booking->getDepositReminderSentAt(), 'Erinnerung muss nach dem Request versendet worden sein');
        $this->assertSame('wait_for_pay', $booking->getStatus());
    }

    public function testSecondRunWithinThrottleIntervalIsSkipped(): void
    {
        $booking = $this->createOverdueBooking();
        $booking->setDepositReminderSentAt(null);
        $this->entityManager->flush();

        $subscriber = $this->createSubscriber();
        $subscriber->onKernelTerminate($this->terminateEvent('/'));

        // Neue, zweite überfällige Buchung: darf wegen Drosselung nicht verarbeitet werden
        $second = $this->createOverdueBooking();
        $subscriber->onKernelTerminate($this->terminateEvent('/'));

        $this->entityManager->refresh($second);
        $this->assertNull($second->getDepositReminderSentAt());
    }

    public function testSubRequestsAndProfilerAreIgnored(): void
    {
        $booking = $this->createOverdueBooking();

        $subscriber = $this->createSubscriber();
        $subscriber->onKernelTerminate($this->terminateEvent('/_profiler/open'));

        $this->entityManager->refresh($booking);
        $this->assertNull($booking->getDepositReminderSentAt());
    }

    private function terminateEvent(string $path): TerminateEvent
    {
        $kernel = static::createKernel();
        $request = Request::create($path);

        return new TerminateEvent($kernel, $request, new \Symfony\Component\HttpFoundation\Response());
    }

    private function createSubscriber(): PaymentProcessingSubscriber
    {
        $cacheDir = sys_get_temp_dir() . '/payments-test-' . uniqid();
        @mkdir($cacheDir);

        return new PaymentProcessingSubscriber(
            static::getContainer()->get(PaymentService::class),
            new \Psr\Log\NullLogger(),
            $cacheDir,
        );
    }

    private function createOverdueBooking(): Booking
    {
        $container = static::getContainer();
        /** @var SettingsService $settings */
        $settings = $container->get(SettingsService::class);
        $settings->set(SettingsService::KEY_PAYMENT_DEPOSIT_ENABLED, 'on');
        $settings->set(SettingsService::KEY_PAYMENT_DEADLINE_DAYS, '7');

        $room = new Room();
        $room->setName('Seeblick');
        $room->setSlug('seeblick-' . substr(bin2hex(random_bytes(4)), 0, 8));
        $room->setCapacity(4);
        $room->setBasePrice('100.00');
        $room->setIsActive(true);
        $this->entityManager->persist($room);

        $booking = new Booking();
        $booking->setRoom($room);
        $booking->setStartDate(new \DateTime('2030-07-01'));
        $booking->setEndDate(new \DateTime('2030-07-05'));
        $booking->setGuestName('Testgast');
        $booking->setGuestEmail('gast@example.com');
        $booking->setTotalPrice('400.00');
        $booking->setSource('website');
        $booking->setStatus('confirmed');
        $booking->setBookingHash(bin2hex(random_bytes(16)));
        $this->entityManager->persist($booking);
        $this->entityManager->flush();

        /** @var PaymentService $paymentService */
        $paymentService = $container->get(PaymentService::class);
        $paymentService->applyDepositPayment($booking, new \DateTimeImmutable('-8 days'));

        return $booking;
    }
}
