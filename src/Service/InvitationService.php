<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\AdminInvitation;
use App\Entity\User;
use App\Repository\AdminInvitationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Erstellt und verwaltet Einladungslinks für weitere Admin-Konten.
 * Nach dem Bootstrap-Admin ist eine Registrierung nur noch mit
 * gültiger Einladung möglich.
 */
class InvitationService
{
    public function __construct(
        private readonly AdminInvitationRepository $invitationRepository,
        private readonly EntityManagerInterface $em,
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
        private readonly string $frontendUrl,
        private readonly int $invitationTtlSeconds = 604800,
        private readonly string $fromEmail = 'noreply@localhost',
        private readonly string $fromName = '',
    ) {}

    public function create(string $email, ?User $invitedBy): AdminInvitation
    {
        $email = trim(strtolower($email));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new BadRequestHttpException('Ungültige E-Mail-Adresse.');
        }

        if ($this->em->getRepository(User::class)->findOneBy(['email' => $email])) {
            throw new BadRequestHttpException('Diese E-Mail ist bereits registriert.');
        }

        $openInvitation = $this->invitationRepository->findOneBy(['email' => $email]);
        if ($openInvitation !== null && $openInvitation->isUsable()) {
            throw new BadRequestHttpException('Für diese E-Mail existiert bereits eine aktive Einladung.');
        }

        $token = bin2hex(random_bytes(32));

        $invitation = new AdminInvitation();
        $invitation->setEmail($email)
            ->setTokenHash(hash('sha256', $token))
            ->setExpiresAt(new \DateTimeImmutable(sprintf('+%d seconds', $this->invitationTtlSeconds)))
            ->setInvitedBy($invitedBy);

        $this->invitationRepository->save($invitation, true);

        $this->sendInvitationEmail($invitation, $token);

        return $invitation;
    }

    public function findByToken(string $token): ?AdminInvitation
    {
        return $this->invitationRepository->findUsableByToken($token);
    }

    public function markUsed(AdminInvitation $invitation): void
    {
        $invitation->setUsedAt(new \DateTimeImmutable());
        $this->invitationRepository->save($invitation, true);
    }

    private function sendInvitationEmail(AdminInvitation $invitation, string $token): void
    {
        $registerUrl = sprintf(
            '%s/register?invite=%s',
            rtrim($this->frontendUrl, '/'),
            $token
        );

        $email = (new Email())
            ->from($this->fromName !== '' ? new Address($this->fromEmail, $this->fromName) : new Address($this->fromEmail))
            ->to($invitation->getEmail())
            ->subject('Einladung zum Admin-Bereich')
            ->html(sprintf(
                '<p>Hallo,</p>'
                . '<p>Sie wurden eingeladen, ein Admin-Konto für die Altstadtferienwohnung Stralsund zu erstellen.</p>'
                . '<p><a href="%s">Konto erstellen</a></p>'
                . '<p>Dieser Einladungslink ist %d Tage gültig und kann nur einmal verwendet werden.</p>',
                htmlspecialchars($registerUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
                (int) ($this->invitationTtlSeconds / 86400)
            ));

        try {
            $this->mailer->send($email);
        } catch (\Throwable $e) {
            $this->logger->warning('Einladungs-E-Mail konnte nicht versendet werden', [
                'email' => \App\Support\PiiMask::email($invitation->getEmail()),
                'error' => $e->getMessage(),
            ]);
        }
    }
}
