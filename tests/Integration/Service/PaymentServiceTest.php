<?php
declare(strict_types=1);

namespace App\Tests\Integration\Service;

use App\Entity\Booking;
use App\Entity\Room;
use App\Enum\PaymentStatus;
use App\Repository\PaymentRepository;
use App\Service\PaymentService;
use App\Service\SettingsService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Vollständige Prüfung der Anzahlungs-Logik:
 * Aktivierung, Berechnung von Betrag und Frist, Rechnungsanlage,
 * Zahlungseingang, Erinnerung und automatische Storno.
 */
class PaymentServiceTest extends KernelTestCase
{
    private EntityManagerInterface $entityManager;
    private PaymentService $paymentService;
    private SettingsService $settingsService;
    private PaymentRepository $paymentRepository;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        static::bootKernel();
        $container = static::getContainer();

        $this->entityManager = $container->get('doctrine')->getManager();
        $schemaTool = new SchemaTool($this->entityManager);
        $metadatas = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadatas);
        $schemaTool->createSchema($metadatas);

        $this->paymentService = $container->get(PaymentService::class);
        $this->settingsService = $container->get(SettingsService::class);
        $this->paymentRepository = $container->get(PaymentRepository::class);
    }

    public function testApplyDepositPaymentIsSkippedWhenDisabled(): void
    {
        $this->setSetting(SettingsService::KEY_PAYMENT_DEPOSIT_ENABLED, 'off');

        $booking = $this->createBooking('2030-07-01', '2030-07-05');
        $this->paymentService->applyDepositPayment($booking, new \DateTimeImmutable('2030-06-01'));

        $this->assertSame('none', $booking->getPaymentStatus());
        $this->assertSame('confirmed', $booking->getStatus());
        $this->assertNull($booking->getDepositAmount());
        $this->assertSame(0, \count($this->paymentRepository->findAll()));
    }

    public function testApplyDepositPaymentSetsWaitForPayAndCreatesInvoice(): void
    {
        $this->setSetting(SettingsService::KEY_PAYMENT_DEPOSIT_ENABLED, 'on');
        $this->setSetting(SettingsService::KEY_PAYMENT_DEPOSIT_PERCENT, '30');
        $this->setSetting(SettingsService::KEY_PAYMENT_DEADLINE_DAYS, '7');

        $booking = $this->createBooking('2030-07-01', '2030-07-05');
        $this->paymentService->applyDepositPayment($booking, new \DateTimeImmutable('2030-06-01'));

        $this->assertSame('wait_for_pay', $booking->getPaymentStatus());
        $this->assertSame('wait_for_pay', $booking->getStatus());
        $this->assertSame('120.00', $booking->getDepositAmount());
        $this->assertSame('2030-06-08', $booking->getDepositDueDate()->format('Y-m-d'));

        $invoice = $this->paymentRepository->findOneByBookingAndType($booking, \App\Enum\PaymentType::DEPOSIT);
        $this->assertNotNull($invoice);
        $this->assertSame('120.00', $invoice->getAmount());
        $this->assertSame('open', $invoice->getStatus());
        $this->assertSame('2030-06-08', $invoice->getDueDate()->format('Y-m-d'));
        $this->assertMatchesRegularExpression('/^RA-\d{4}-\d{4}$/', $invoice->getInvoiceNumber());
    }

    public function testApplyDepositPaymentExcludesManualBookingsBySetting(): void
    {
        $this->setSetting(SettingsService::KEY_PAYMENT_DEPOSIT_ENABLED, 'on');
        $this->setSetting(SettingsService::KEY_PAYMENT_EXCLUDE_MANUAL, 'on');

        $booking = $this->createBooking('2030-07-01', '2030-07-05', 'manual');
        $this->paymentService->applyDepositPayment($booking, new \DateTimeImmutable('2030-06-01'));

        $this->assertSame('none', $booking->getPaymentStatus());
        $this->assertSame(0, \count($this->paymentRepository->findAll()));

        $this->setSetting(SettingsService::KEY_PAYMENT_EXCLUDE_MANUAL, 'off');
        $this->paymentService->applyDepositPayment($booking, new \DateTimeImmutable('2030-06-01'));
        $this->assertSame('wait_for_pay', $booking->getPaymentStatus());
    }

    public function testMarkDepositReceivedConfirmsBookingAndClosesInvoice(): void
    {
        $booking = $this->createWaitForPayBooking('2030-07-01', '2030-07-05');

        $result = $this->paymentService->markPaymentReceived($booking, 'deposit', new \DateTimeImmutable('2030-06-03 10:00'));

        $this->assertTrue($result['success']);
        $this->assertSame('deposit_paid', $booking->getPaymentStatus());
        $this->assertSame('confirmed', $booking->getStatus());
        $this->assertNotNull($booking->getDepositPaidAt());

        $invoice = $this->paymentRepository->findOneByBookingAndType($booking, \App\Enum\PaymentType::DEPOSIT);
        $this->assertSame('paid', $invoice->getStatus());
        $this->assertNotNull($invoice->getPaidAt());

        $again = $this->paymentService->markPaymentReceived($booking, 'deposit');
        $this->assertFalse($again['success']);
        $this->assertSame('ALREADY_PAID', $again['error']);
    }

    public function testMarkFinalPaymentCreatesAndClosesFinalInvoice(): void
    {
        $booking = $this->createWaitForPayBooking('2030-07-01', '2030-07-05');
        $this->paymentService->markPaymentReceived($booking, 'deposit', new \DateTimeImmutable('2030-06-03'));

        $result = $this->paymentService->markPaymentReceived($booking, 'final', new \DateTimeImmutable('2030-07-06'));

        $this->assertTrue($result['success']);
        $this->assertSame('fully_paid', $booking->getPaymentStatus());

        $final = $this->paymentRepository->findOneByBookingAndType($booking, \App\Enum\PaymentType::FINAL);
        $this->assertNotNull($final);
        $this->assertSame('280.00', $final->getAmount());
        $this->assertSame('paid', $final->getStatus());
        $this->assertMatchesRegularExpression('/^RR-\d{4}-\d{4}$/', $final->getInvoiceNumber());
    }

    public function testMarkPaymentRejectsInvalidTypeAndCancelledBooking(): void
    {
        $booking = $this->createWaitForPayBooking('2030-07-01', '2030-07-05');

        $invalid = $this->paymentService->markPaymentReceived($booking, 'invalid');
        $this->assertFalse($invalid['success']);
        $this->assertSame('INVALID_PAYMENT_TYPE', $invalid['error']);

        $booking->setStatus('cancelled');
        $cancelled = $this->paymentService->markPaymentReceived($booking, 'deposit');
        $this->assertFalse($cancelled['success']);
        $this->assertSame('BOOKING_CANCELLED', $cancelled['error']);
    }

    public function testProcessDueDepositsSendsReminderAfterDeadline(): void
    {
        $this->setSetting(SettingsService::KEY_PAYMENT_GRACE_DAYS, '3');
        $booking = $this->createWaitForPayBooking('2030-07-01', '2030-07-05');
        // Frist abgelaufen, Erinnerung noch nicht gesendet
        $this->assertNull($booking->getDepositReminderSentAt());

        $result = $this->paymentService->processDueDeposits(new \DateTimeImmutable('2030-06-10'));

        $this->assertSame(1, $result['reminders']);
        $this->assertSame(0, $result['cancellations']);
        $this->assertNotNull($booking->getDepositReminderSentAt());
        $this->assertSame('2030-06-10', $booking->getDepositReminderSentAt()->format('Y-m-d'));
        // Löschfrist = Frist (2030-06-08) + 3 Tage
        $this->assertSame('2030-06-11', $booking->getDepositCancelDate()->format('Y-m-d'));
        $this->assertSame('wait_for_pay', $booking->getStatus());
    }

    public function testProcessDueDepositsDoesNothingBeforeDeadline(): void
    {
        $booking = $this->createWaitForPayBooking('2030-07-01', '2030-07-05');

        $result = $this->paymentService->processDueDeposits(new \DateTimeImmutable('2030-06-05'));

        $this->assertSame(0, $result['reminders']);
        $this->assertSame(0, $result['cancellations']);
        $this->assertNull($booking->getDepositReminderSentAt());
    }

    public function testProcessDueDepositsCancelsAfterGracePeriod(): void
    {
        $booking = $this->createWaitForPayBooking('2030-07-01', '2030-07-05');

        // Erster Lauf sendet Erinnerung und setzt Löschfrist
        $this->paymentService->processDueDeposits(new \DateTimeImmutable('2030-06-08'));

        // Zweiter Lauf nach Löschfrist storniert
        $result = $this->paymentService->processDueDeposits(new \DateTimeImmutable('2030-06-12'));

        $this->assertSame(1, $result['cancellations']);
        $this->assertSame('cancelled', $booking->getStatus());
        $this->assertSame('none', $booking->getPaymentStatus());

        $invoice = $this->paymentRepository->findOneByBookingAndType($booking, \App\Enum\PaymentType::DEPOSIT);
        $this->assertSame('cancelled', $invoice->getStatus());
    }

    public function testIsOverdueOnlyForExpiredWaitForPay(): void
    {
        $booking = $this->createWaitForPayBooking('2030-07-01', '2030-07-05');

        $this->assertFalse($this->paymentService->isOverdue($booking, new \DateTimeImmutable('2030-06-05')));
        $this->assertTrue($this->paymentService->isOverdue($booking, new \DateTimeImmutable('2030-06-09')));

        $this->paymentService->markPaymentReceived($booking, 'deposit');
        $this->assertFalse($this->paymentService->isOverdue($booking, new \DateTimeImmutable('2030-06-09')));
    }

    public function testPublicPaymentInfoContainsDepositDetails(): void
    {
        $this->setSetting(SettingsService::KEY_PAYMENT_BANK_DETAILS, "Kontoinhaber: Test\nIBAN: DE00 0000");
        $booking = $this->createWaitForPayBooking('2030-07-01', '2030-07-05');

        $info = $this->paymentService->publicPaymentInfo($booking);

        $this->assertSame('wait_for_pay', $info['status']);
        $this->assertSame(120.0, $info['deposit_amount']);
        $this->assertSame('2030-06-08', $info['deposit_due_date']);
        $this->assertSame(280.0, $info['remaining_amount']);
        $this->assertFalse($info['deposit_paid']);
        $this->assertStringContainsString('DE00 0000', $info['bank_details']);
        $this->assertSame($booking->getBookingHash(), $info['booking_reference']);

        $this->paymentService->markPaymentReceived($booking, 'deposit');
        $this->assertTrue($this->paymentService->publicPaymentInfo($booking)['deposit_paid']);
    }

    private function createWaitForPayBooking(string $start, string $end): Booking
    {
        $this->setSetting(SettingsService::KEY_PAYMENT_DEPOSIT_ENABLED, 'on');
        $this->setSetting(SettingsService::KEY_PAYMENT_DEPOSIT_PERCENT, '30');
        $this->setSetting(SettingsService::KEY_PAYMENT_DEADLINE_DAYS, '7');
        $this->setSetting(SettingsService::KEY_PAYMENT_GRACE_DAYS, '3');

        $booking = $this->createBooking($start, $end);
        $this->paymentService->applyDepositPayment($booking, new \DateTimeImmutable('2030-06-01'));

        return $booking;
    }

    private function createBooking(string $start, string $end, string $source = 'website'): Booking
    {
        $room = new Room();
        $room->setName('Seeblick');
        $room->setSlug('seeblick-' . uniqid());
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
        $booking->setSource($source);
        $booking->setStatus('confirmed');
        $booking->setBookingHash(bin2hex(random_bytes(16)));
        $this->entityManager->persist($booking);
        $this->entityManager->flush();

        return $booking;
    }

    private function setSetting(string $key, string $value): void
    {
        $errors = $this->settingsService->set($key, $value);
        $this->assertSame([], $errors);
    }
}
