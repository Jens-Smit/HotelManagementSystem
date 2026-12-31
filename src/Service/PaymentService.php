<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\Booking;
use App\Entity\Payment;
use App\Enum\BookingStatus;
use App\Enum\PaymentInvoiceStatus;
use App\Enum\PaymentStatus;
use App\Enum\PaymentType;
use App\Repository\PaymentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Teilzahlung per Überweisung (Anzahlung):
 *  - versetzt neue Buchungen in den Zustand "wartet auf Zahlung",
 *  - legt Rechnungs-/Zahlungssätze für Anzahlung und Abschlusszahlung an,
 *  - verbucht Zahlungseingänge aus dem Admin-Bereich,
 *  - verschickt Erinnerungen und storniert bei fristlosem Ausbleiben der Zahlung.
 */
class PaymentService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PaymentRepository $paymentRepository,
        private readonly SettingsService $settingsService,
        private readonly PaymentMailService $mailService,
        private readonly TemplateService $templateService,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * Wendet die Anzahlungspflicht auf eine Buchung an: berechnet Betrag und Frist,
     * setzt Status "wartet auf Zahlung" und legt die Anzahlungsrechnung an.
     *
     * Muss innerhalb eines offenen Flush-Kontexts der Buchung aufgerufen werden;
     * persistiert und flush't selbst.
     */
    public function applyDepositPayment(Booking $booking, ?\DateTimeInterface $today = null): void
    {
        if (!$this->settingsService->isDepositPaymentEnabled()) {
            return;
        }

        if ($booking->getSource() === 'manual' && $this->settingsService->isManualBookingExcluded()) {
            return;
        }

        $today ??= new \DateTimeImmutable('today');
        $percent = $this->settingsService->getDepositPercent();
        $deadlineDays = $this->settingsService->getDepositDeadlineDays();

        $depositAmount = round(((float) $booking->getTotalPrice() * $percent) / 100, 2);
        $dueDate = (new \DateTime($today->format('Y-m-d')))->modify(sprintf('+%d days', $deadlineDays));

        $booking->setPaymentStatus(PaymentStatus::WAIT_FOR_PAY->value);
        $booking->setStatus(BookingStatus::WAIT_FOR_PAY->value);
        $booking->setDepositAmount(number_format($depositAmount, 2, '.', ''));
        $booking->setDepositDueDate($dueDate);

        $this->createInvoice($booking, PaymentType::DEPOSIT, $depositAmount, $dueDate);

        $this->entityManager->flush();

        $this->mailService->sendDepositRequest($booking);
    }

    /**
     * Zahlungseingang im Admin-Bereich abhaken.
     *
     * @param 'deposit'|'final' $type
     * @return array{success: bool, error?: string, message?: string}
     */
    public function markPaymentReceived(Booking $booking, string $type, ?\DateTimeInterface $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $paymentType = PaymentType::tryFrom($type);
        if ($paymentType === null) {
            return ['success' => false, 'error' => 'INVALID_PAYMENT_TYPE', 'message' => sprintf('Ungültige Zahlungsart: %s', $type)];
        }

        if ($booking->getStatus() === BookingStatus::CANCELLED->value) {
            return ['success' => false, 'error' => 'BOOKING_CANCELLED', 'message' => 'Stornierte Buchungen können nicht verändert werden.'];
        }

        if ($paymentType === PaymentType::DEPOSIT) {
            if ($booking->getPaymentStatus() === PaymentStatus::DEPOSIT_PAID->value
                || $booking->getPaymentStatus() === PaymentStatus::FULLY_PAID->value) {
                return ['success' => false, 'error' => 'ALREADY_PAID', 'message' => 'Die Anzahlung ist bereits als eingegangen vermerkt.'];
            }

            $booking->setDepositPaidAt(new \DateTime($now->format('Y-m-d H:i:s')));
            $booking->setPaymentStatus(PaymentStatus::DEPOSIT_PAID->value);
            $booking->setStatus(BookingStatus::CONFIRMED->value);

            $invoice = $this->paymentRepository->findOneByBookingAndType($booking, PaymentType::DEPOSIT);
            if ($invoice !== null) {
                $invoice->setStatus(PaymentInvoiceStatus::PAID->value);
                $invoice->setPaidAt(new \DateTime($now->format('Y-m-d H:i:s')));
            }
        } else {
            $amount = round((float) $booking->getTotalPrice() - (float) ($booking->getDepositAmount() ?? '0'), 2);
            if ($amount <= 0) {
                return ['success' => false, 'error' => 'NOTHING_TO_PAY', 'message' => 'Für diese Buchung ist keine Abschlusszahlung offen.'];
            }

            $booking->setPaymentStatus(PaymentStatus::FULLY_PAID->value);

            $invoice = $this->paymentRepository->findOneByBookingAndType($booking, PaymentType::FINAL);
            if ($invoice === null) {
                $invoice = $this->createInvoice($booking, PaymentType::FINAL, $amount, null);
            }
            $invoice->setStatus(PaymentInvoiceStatus::PAID->value);
            $invoice->setPaidAt(new \DateTime($now->format('Y-m-d H:i:s')));
        }

        $this->entityManager->flush();

        return ['success' => true];
    }

    /**
     * Erstellt die Rechnung für die Abschlusszahlung (ohne sie als bezahlt zu markieren).
     */
    public function createFinalInvoice(Booking $booking): ?Payment
    {
        if ($this->paymentRepository->findOneByBookingAndType($booking, PaymentType::FINAL) !== null) {
            return null;
        }

        $amount = round((float) $booking->getTotalPrice() - (float) ($booking->getDepositAmount() ?? '0'), 2);
        if ($amount <= 0) {
            return null;
        }

        return $this->createInvoice($booking, PaymentType::FINAL, $amount, null);
    }

    /**
     * Fällige Anzahlungen verarbeiten (Erinnerung und Storno).
     *
     * @return array{reminders: int, cancellations: int, errors: int}
     */
    public function processDueDeposits(?\DateTimeInterface $today = null): array
    {
        $today ??= new \DateTimeImmutable('today');
        $result = ['reminders' => 0, 'cancellations' => 0, 'errors' => 0];

        $bookings = $this->entityManager->getRepository(Booking::class)->findBy([
            'status' => BookingStatus::WAIT_FOR_PAY->value,
            'paymentStatus' => PaymentStatus::WAIT_FOR_PAY->value,
        ]);

        foreach ($bookings as $booking) {
            try {
                if ($this->sendReminderIfNeeded($booking, $today)) {
                    $result['reminders']++;
                }
                if ($this->cancelIfNeeded($booking, $today)) {
                    $result['cancellations']++;
                }
            } catch (\Throwable $e) {
                $result['errors']++;
                $this->logger->error('Verarbeitung der Anzahlung fehlgeschlagen', [
                    'booking_id' => $booking->getId()?->toRfc4122(),
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->entityManager->flush();

        return $result;
    }

    /**
     * Storniert offene Rechnungen einer Buchung (z.B. bei Gast-Storno).
     */
    public function cancelOpenInvoices(Booking $booking): void
    {
        $invoice = $this->paymentRepository->findOneByBookingAndType($booking, PaymentType::DEPOSIT);
        if ($invoice !== null && $invoice->getStatus() === PaymentInvoiceStatus::OPEN->value) {
            $invoice->setStatus(PaymentInvoiceStatus::CANCELLED->value);
            $this->entityManager->flush();
        }
    }

    /**
     * Sendet die Erinnerung mit Löschfrist, wenn die Zahlungsfrist abgelaufen ist
     * und noch keine Erinnerung verschickt wurde.
     */
    public function sendReminderIfNeeded(Booking $booking, \DateTimeInterface $today): bool
    {
        if ($booking->getDepositReminderSentAt() !== null) {
            return false;
        }

        $dueDate = $booking->getDepositDueDate();
        if ($dueDate === null || $today->format('Y-m-d') < $dueDate->format('Y-m-d')) {
            return false;
        }

        $cancelDate = $booking->getDepositCancelDate();
        if ($cancelDate === null) {
            $grace = $this->settingsService->getDepositGraceDays();
            $cancelDate = (new \DateTime($dueDate->format('Y-m-d')))->modify(sprintf('+%d days', $grace));
            $booking->setDepositCancelDate($cancelDate);
        }

        $this->mailService->sendDepositReminder($booking);
        $booking->setDepositReminderSentAt(new \DateTime($today->format('Y-m-d H:i:s')));

        return true;
    }

    /**
     * Storniert die Buchung, wenn die Löschfrist nach der Erinnerung abgelaufen ist.
     */
    public function cancelIfNeeded(Booking $booking, \DateTimeInterface $today): bool
    {
        $cancelDate = $booking->getDepositCancelDate();
        if ($cancelDate === null || $today->format('Y-m-d') < $cancelDate->format('Y-m-d')) {
            return false;
        }

        $booking->setStatus(BookingStatus::CANCELLED->value);
        $booking->setPaymentStatus(PaymentStatus::NONE->value);

        $invoice = $this->paymentRepository->findOneByBookingAndType($booking, PaymentType::DEPOSIT);
        if ($invoice !== null && $invoice->getStatus() === PaymentInvoiceStatus::OPEN->value) {
            $invoice->setStatus(PaymentInvoiceStatus::CANCELLED->value);
        }

        $this->mailService->sendDepositCancellation($booking);

        return true;
    }

    /**
     * Ist die Zahlungsfrist überschritten (für farbliche Markierung im Admin)?
     */
    public function isOverdue(Booking $booking, ?\DateTimeInterface $today = null): bool
    {
        $today ??= new \DateTimeImmutable('today');

        return $booking->getStatus() === BookingStatus::WAIT_FOR_PAY->value
            && $booking->getDepositDueDate() !== null
            && $today->format('Y-m-d') > $booking->getDepositDueDate()->format('Y-m-d');
    }

    /**
     * Öffentliche Zahlungsinfo für die Buchungsbestätigung im Web.
     *
     * @return array<string, mixed>|null
     */
    public function publicPaymentInfo(Booking $booking): ?array
    {
        if ($booking->getPaymentStatus() === PaymentStatus::NONE->value
            || $booking->getDepositAmount() === null) {
            return null;
        }

        return [
            'status' => $booking->getPaymentStatus(),
            'deposit_percent' => $this->settingsService->getDepositPercent(),
            'deposit_amount' => (float) $booking->getDepositAmount(),
            'deposit_due_date' => $booking->getDepositDueDate()?->format('Y-m-d'),
            'deposit_paid' => $booking->getDepositPaidAt() !== null,
            'total_price' => (float) $booking->getTotalPrice(),
            'remaining_amount' => round((float) $booking->getTotalPrice() - (float) $booking->getDepositAmount(), 2),
            'bank_details' => $this->settingsService->getBankDetails(),
            'booking_reference' => $booking->getBookingHash(),
        ];
    }

    /**
     * Rendert die Rechnung als HTML über die gepflegte Vorlage.
     *
     * @return array{subject: ?string, body: string}|null
     */
    public function renderInvoice(Payment $payment, Booking $booking): ?array
    {
        $key = $payment->getType() === PaymentType::DEPOSIT->value
            ? TemplateService::KEY_INVOICE_DEPOSIT
            : TemplateService::KEY_INVOICE_FINAL;

        $finalAmount = round((float) $booking->getTotalPrice() - (float) ($booking->getDepositAmount() ?? '0'), 2);

        $values = [
            'guest_name' => $booking->getGuestName(),
            'room_name' => $booking->getRoom()->getName(),
            'start_date' => $booking->getStartDate()->format('d.m.Y'),
            'end_date' => $booking->getEndDate()->format('d.m.Y'),
            'total_price' => number_format((float) $booking->getTotalPrice(), 2, ',', '.'),
            'deposit_percent' => (string) $this->settingsService->getDepositPercent(),
            'deposit_amount' => number_format((float) ($booking->getDepositAmount() ?? '0'), 2, ',', '.'),
            'deposit_due_date' => $booking->getDepositDueDate()?->format('d.m.Y') ?? '',
            'final_amount' => number_format($finalAmount, 2, ',', '.'),
            'invoice_number' => $payment->getInvoiceNumber(),
            'booking_reference' => $booking->getBookingHash(),
            'bank_details' => nl2br($this->settingsService->getBankDetails()),
        ];

        return $this->templateService->render($key, $values);
    }

    private function createInvoice(Booking $booking, PaymentType $type, float $amount, ?\DateTimeInterface $dueDate): Payment
    {
        $payment = new Payment();
        $payment->setBooking($booking);
        $payment->setType($type->value);
        $payment->setAmount(number_format($amount, 2, '.', ''));
        $payment->setDueDate($dueDate);
        $payment->setInvoiceNumber($this->nextInvoiceNumber($type));

        $this->entityManager->persist($payment);

        return $payment;
    }

    private function nextInvoiceNumber(PaymentType $type): string
    {
        $year = (int) (new \DateTime())->format('Y');
        $prefix = $type === PaymentType::DEPOSIT ? 'RA' : 'RR';
        $pattern = $prefix . '-' . $year . '-%';

        $last = $this->entityManager->createQuery(
            "SELECT MAX(p.invoiceNumber) FROM App\Entity\Payment p WHERE p.invoiceNumber LIKE :pattern"
        )->setParameter('pattern', $pattern)->getSingleScalarResult();

        $sequence = 0;
        if (\is_string($last) && preg_match('/-(\d+)$/', $last, $matches)) {
            $sequence = (int) $matches[1];
        }

        return sprintf('%s-%s-%04d', $prefix, $year, $sequence + 1);
    }
}
