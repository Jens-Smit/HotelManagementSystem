<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\GuestAccessToken;
use App\Repository\BookingRepository;
use App\Repository\GuestAccessTokenRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Magic-Link-Zugang für Gäste: Bei Eingabe der E-Mail im Login-Formular
 * erhält der Gast – sofern eine anstehende oder laufende Reise existiert –
 * einen Link mit 15 Minuten Gültigkeit für den Gäste-Bereich.
 * Ohne aktive Reise wird keine E-Mail versendet.
 */
class MagicLinkService
{
    public const TTL_SECONDS = 900;

    public function __construct(
        private readonly BookingRepository $bookingRepository,
        private readonly GuestAccessTokenRepository $tokenRepository,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        private readonly string $frontendUrl,
        private readonly string $fromEmail,
        private readonly string $fromName = '',
    ) {}

    /**
     * Erstellt einen Magic-Link für die E-Mail, sofern eine aktive Reise existiert.
     * Gibt den Klartext-Token zurück oder null, wenn keine Reise vorliegt
     * (dann wird auch keine E-Mail versendet).
     */
    public function requestForEmail(string $email): ?string
    {
        $email = trim(strtolower($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        $activeBookings = $this->bookingRepository->findActiveByGuestEmail($email);
        if ($activeBookings === []) {
            return null;
        }

        $token = bin2hex(random_bytes(32));

        $accessToken = new GuestAccessToken();
        $accessToken->setGuestEmail($email)
            ->setTokenHash(hash('sha256', $token))
            ->setExpiresAt(new \DateTimeImmutable(sprintf('+%d seconds', self::TTL_SECONDS)));

        $this->tokenRepository->save($accessToken, true);

        $this->sendMagicLinkEmail($email, $token);

        return $token;
    }

    public function findValidToken(string $token): ?GuestAccessToken
    {
        return $this->tokenRepository->findValidByToken($token);
    }

    private function sendMagicLinkEmail(string $email, string $token): void
    {
        $guestUrl = sprintf(
            '%s/guest/reservation?token=%s',
            rtrim($this->frontendUrl, '/'),
            $token
        );

        $message = (new Email())
            ->from($this->fromName !== '' ? new Address($this->fromEmail, $this->fromName) : new Address($this->fromEmail))
            ->to($email)
            ->subject('Ihr Zugang zur Reservierungsübersicht')
            ->html(sprintf(
                '<p>Hallo,</p>'
                . '<p>Öffnen Sie über den folgenden Link Ihre Reservierungsübersicht mit allen Informationen zu Ihrer Reise:</p>'
                . '<p><a href="%s">Zur Reservierung</a></p>'
                . '<p>Dieser Link ist %d Minuten gültig und erlaubt nur den Zugriff auf Ihre eigene Reservierung.</p>',
                htmlspecialchars($guestUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                (int) (self::TTL_SECONDS / 60)
            ));

        try {
            $this->mailer->send($message);
        } catch (\Throwable $e) {
            $this->logger->warning('Magic-Link-E-Mail konnte nicht versendet werden', [
                'guest' => \App\Support\PiiMask::email($email),
                'error' => $e->getMessage(),
            ]);
        }
    }
}
