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
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Versand aller Zahlungs-E-Mails über die im Admin-Bereich gepflegten Vorlagen.
 * Fehlschläge beim Versand (z.B. fehlender SMTP in der Testumgebung) werden
 * geloggt, werfen aber keine Exception nach außen.
 */
class PaymentMailService
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly TemplateService $templateService,
        private readonly SettingsService $settingsService,
        private readonly LoggerInterface $logger,
        private readonly string $fromEmail,
        private readonly string $fromName = '',
    ) {}

    public function sendBookingConfirmation(Booking $booking): bool
    {
        return $this->send(TemplateService::KEY_BOOKING_CONFIRMATION, $booking, [
            'booking_reference' => $booking->getBookingHash(),
        ]);
    }

    public function sendDepositRequest(Booking $booking): bool
    {
        return $this->send(TemplateService::KEY_DEPOSIT_REQUEST, $booking, ['booking_reference' => $booking->getBookingHash()]);
    }

    public function sendDepositReminder(Booking $booking): bool
    {
        return $this->send(TemplateService::KEY_DEPOSIT_REMINDER, $booking, [
            'booking_reference' => $booking->getBookingHash(),
            'cancel_date' => $this->formatDate($booking->getDepositCancelDate()),
        ]);
    }

    public function sendDepositCancellation(Booking $booking): bool
    {
        return $this->send(TemplateService::KEY_DEPOSIT_CANCELLED, $booking, [
            'booking_reference' => $booking->getBookingHash(),
            'cancel_date' => $this->formatDate($booking->getDepositCancelDate()),
        ]);
    }

    /**
     * @param array<string, string> $extra
     */
    private function send(string $templateKey, Booking $booking, array $extra = []): bool
    {
        $rendered = $this->templateService->render($templateKey, array_merge($this->placeholderValues($booking), $extra));
        if ($rendered['subject'] === null) {
            $this->logger->error('Zahlungs-E-Mail ohne Betreff abgewiesen', ['template' => $templateKey]);

            return false;
        }

        try {
            $message = (new Email())
                ->from($this->fromName !== '' ? new Address($this->fromEmail, $this->fromName) : new Address($this->fromEmail))
                ->to($booking->getGuestEmail())
                ->subject($rendered['subject'])
                ->html($rendered['body'])
                ->text(strip_tags(preg_replace('/<br\s*\/?>/', "\n", $rendered['body']) ?? $rendered['body']));

            $this->mailer->send($message);

            return true;
        } catch (\Throwable $e) {
            $this->logger->warning('Zahlungs-E-Mail konnte nicht versendet werden', [
                'template' => $templateKey,
                'booking' => $booking->getId()?->toRfc4122(),
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * @return array<string, string>
     */
    private function placeholderValues(Booking $booking): array
    {
        $finalAmount = round(max(0.0, (float) $booking->getTotalPrice() - (float) ($booking->getDepositAmount() ?? '0')), 2);

        return [
            'guest_name' => $booking->getGuestName(),
            'room_name' => $booking->getRoom()->getName(),
            'start_date' => $booking->getStartDate()->format('d.m.Y'),
            'end_date' => $booking->getEndDate()->format('d.m.Y'),
            'nights' => (string) $booking->getStartDate()->diff($booking->getEndDate())->days,
            'total_price' => number_format((float) $booking->getTotalPrice(), 2, ',', '.'),
            'deposit_percent' => (string) $this->settingsService->getDepositPercent(),
            'deposit_amount' => number_format((float) ($booking->getDepositAmount() ?? '0'), 2, ',', '.'),
            'deposit_due_date' => $this->formatDate($booking->getDepositDueDate()),
            'final_amount' => number_format($finalAmount, 2, ',', '.'),
            'bank_details' => nl2br($this->settingsService->getBankDetails() ?: 'Bankverbindung bitte erfragen.'),
        ];
    }

    private function formatDate(?\DateTimeInterface $date): string
    {
        return $date !== null ? $date->format('d.m.Y') : '';
    }
}
