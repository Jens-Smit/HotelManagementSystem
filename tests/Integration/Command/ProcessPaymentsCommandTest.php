<?php
declare(strict_types=1);

namespace App\Tests\Integration\Command;

use App\Entity\Booking;
use App\Entity\Room;
use App\Repository\MessageTemplateRepository;
use App\Service\PaymentService;
use App\Service\SettingsService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Cron-Verarbeitung fälliger Anzahlungen: Erinnerungsmail mit Löschfrist
 * und automatische Stornierung bei fristlosem Zahlungsausbleiben.
 */
class ProcessPaymentsCommandTest extends WebTestCase
{
    private EntityManagerInterface $entityManager;
    private \Symfony\Bundle\FrameworkBundle\KernelBrowser $client;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->entityManager = $this->client->getContainer()->get('doctrine')->getManager();

        $schemaTool = new SchemaTool($this->entityManager);
        $metadatas = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadatas);
        $schemaTool->createSchema($metadatas);
    }

    public function testCommandSendsReminderAndCancelsAfterGracePeriod(): void
    {
        $settings = $this->client->getContainer()->get(SettingsService::class);
        $settings->set(SettingsService::KEY_PAYMENT_DEPOSIT_ENABLED, 'on');
        $settings->set(SettingsService::KEY_PAYMENT_DEPOSIT_PERCENT, '30');
        $settings->set(SettingsService::KEY_PAYMENT_DEADLINE_DAYS, '7');
        $settings->set(SettingsService::KEY_PAYMENT_GRACE_DAYS, '3');

        /** @var PaymentService $paymentService */
        $paymentService = $this->client->getContainer()->get(PaymentService::class);

        $booking = $this->createBooking('2030-07-01', '2030-07-05');
        // Buchung vor 10 Tagen angelegt: Frist (7 Tage) ist abgelaufen, Erinnerung fällig
        $paymentService->applyDepositPayment($booking, new \DateTimeImmutable('-7 days'));
        $this->assertSame('wait_for_pay', $booking->getStatus());

        // 1. Lauf am Tag der abgelaufenen Frist: Erinnerung mit Löschfrist
        $tester = $this->createCommandTester();
        $tester->execute([]);
        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertStringContainsString('1 Erinnerung(en) versendet', $tester->getDisplay());
        $this->assertStringContainsString('0 Buchung(en) storniert', $tester->getDisplay());

        // Erinnerung setzt Löschfrist und Versand-Datum
        $this->entityManager->refresh($booking);
        $this->assertNotNull($booking->getDepositReminderSentAt());
        $this->assertNotNull($booking->getDepositCancelDate());
        $this->assertSame('wait_for_pay', $booking->getStatus());

        // 2. Lauf nach Löschfrist: Storno
        $booking->setDepositCancelDate(new \DateTime('-1 day'));
        $this->entityManager->flush();

        $tester = $this->createCommandTester();
        $tester->execute([]);
        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertStringContainsString('1 Buchung(en) storniert', $tester->getDisplay());

        $this->entityManager->refresh($booking);
        $this->assertSame('cancelled', $booking->getStatus());
        $this->assertSame('none', $booking->getPaymentStatus());
    }

    public function testCommandIsNoOpWhenNothingIsDue(): void
    {
        $settings = $this->client->getContainer()->get(SettingsService::class);
        $settings->set(SettingsService::KEY_PAYMENT_DEPOSIT_ENABLED, 'on');
        $settings->set(SettingsService::KEY_PAYMENT_DEADLINE_DAYS, '7');

        /** @var PaymentService $paymentService */
        $paymentService = $this->client->getContainer()->get(PaymentService::class);

        $booking = $this->createBooking('2030-07-01', '2030-07-05');
        $paymentService->applyDepositPayment($booking, new \DateTimeImmutable('today'));
        $this->assertSame('wait_for_pay', $booking->getStatus());

        $tester = $this->createCommandTester();
        $tester->execute([]);
        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

        $this->entityManager->refresh($booking);
        $this->assertSame('wait_for_pay', $booking->getStatus());
        $this->assertNull($booking->getDepositReminderSentAt());
    }

    public function testCommandCreatesDefaultTemplates(): void
    {
        $repository = $this->client->getContainer()->get(MessageTemplateRepository::class);
        $this->assertSame([], $repository->findAll());

        $tester = $this->createCommandTester();
        $tester->execute([]);

        $this->assertCount(6, $repository->findAll());
    }

    private function createCommandTester(): CommandTester
    {
        $application = new Application(self::$kernel);
        $command = $application->find('app:process-payments');

        return new CommandTester($command);
    }

    private function createBooking(string $start, string $end): Booking
    {
        $room = new Room();
        $room->setName('Seeblick');
        $room->setSlug('seeblick-' . substr(bin2hex(random_bytes(4)), 0, 8));
        $room->setCapacity(4);
        $room->setBasePrice('100.00');
        $room->setIsActive(true);
        $this->entityManager->persist($room);

        $booking = new Booking();
        $booking->setRoom($room);
        $booking->setStartDate(new \DateTime($start));
        $booking->setEndDate(new \DateTime($end));
        $booking->setGuestName('Testgast');
        $booking->setGuestEmail('gast@example.com');
        $booking->setTotalPrice('400.00');
        $booking->setSource('website');
        $booking->setStatus('confirmed');
        $booking->setBookingHash(bin2hex(random_bytes(16)));
        $this->entityManager->persist($booking);
        $this->entityManager->flush();

        return $booking;
    }
}
