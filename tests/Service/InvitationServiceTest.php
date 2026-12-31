<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\AdminInvitation;
use App\Entity\User;
use App\Repository\AdminInvitationRepository;
use App\Service\InvitationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class InvitationServiceTest extends TestCase
{
    private AdminInvitationRepository&MockObject $invitationRepository;
    private EntityManagerInterface&MockObject $em;
    private MailerInterface&MockObject $mailer;

    protected function setUp(): void
    {
        $this->invitationRepository = $this->createMock(AdminInvitationRepository::class);
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->mailer = $this->createMock(MailerInterface::class);
    }

    private function service(): InvitationService
    {
        return new InvitationService(
            $this->invitationRepository,
            $this->em,
            $this->mailer,
            $this->createMock(LoggerInterface::class),
            'http://localhost:3000',
            604800,
            'noreply@example.de',
            'Ferienwohnung Test'
        );
    }

    public function testCreateSavesInvitationAndSendsMail(): void
    {
        $userRepository = $this->createMock(\App\Repository\UserRepository::class);
        $userRepository->method('findOneBy')->willReturn(null);
        $this->em->method('getRepository')->with(User::class)->willReturn($userRepository);
        $this->invitationRepository->method('findOneBy')->willReturn(null);

        $this->invitationRepository->expects($this->once())->method('save');
        $this->mailer->expects($this->once())->method('send')
            ->with(self::callback(static function (Email $email): bool {
                $html = $email->getHtmlBody();
                if (!is_string($html)) {
                    $html = $html->toString();
                }

                return str_contains($html, '/register?invite=')
                    && str_contains($html, '7 Tage')
                    && $email->getTo()[0]->getAddress() === 'neu@example.com';
            }));

        $invitation = $this->service()->create('Neu@Example.com', null);

        $this->assertSame('neu@example.com', $invitation->getEmail());
        $this->assertTrue($invitation->isUsable());
    }

    public function testCreateRejectsInvalidEmail(): void
    {
        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Ungültige E-Mail-Adresse.');

        $this->service()->create('not-an-email', null);
    }

    public function testCreateRejectsAlreadyRegisteredEmail(): void
    {
        $userRepository = $this->createMock(\App\Repository\UserRepository::class);
        $userRepository->method('findOneBy')->willReturn(new User());
        $this->em->method('getRepository')->with(User::class)->willReturn($userRepository);

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Diese E-Mail ist bereits registriert.');

        $this->service()->create('neu@example.com', null);
    }

    public function testCreateRejectsDuplicateOpenInvitation(): void
    {
        $userRepository = $this->createMock(\App\Repository\UserRepository::class);
        $userRepository->method('findOneBy')->willReturn(null);
        $this->em->method('getRepository')->with(User::class)->willReturn($userRepository);

        $open = new AdminInvitation();
        $open->setEmail('neu@example.com')
            ->setTokenHash(hash('sha256', 'x'))
            ->setExpiresAt(new \DateTimeImmutable('+1 day'));
        $this->invitationRepository->method('findOneBy')->willReturn($open);

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Für diese E-Mail existiert bereits eine aktive Einladung.');

        $this->service()->create('neu@example.com', null);
    }

    public function testCreateReplacesExpiredInvitation(): void
    {
        $userRepository = $this->createMock(\App\Repository\UserRepository::class);
        $userRepository->method('findOneBy')->willReturn(null);
        $this->em->method('getRepository')->with(User::class)->willReturn($userRepository);

        $expired = new AdminInvitation();
        $expired->setEmail('neu@example.com')
            ->setTokenHash(hash('sha256', 'x'))
            ->setExpiresAt(new \DateTimeImmutable('-1 day'));
        $this->invitationRepository->method('findOneBy')->willReturn($expired);

        $this->invitationRepository->expects($this->once())->method('save');

        $invitation = $this->service()->create('neu@example.com', null);

        $this->assertTrue($invitation->isUsable());
    }
}
