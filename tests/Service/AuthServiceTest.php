<?php
// tests/Service/AuthServiceTest.php

namespace App\Tests\Service;

use App\DTO\RegisterRequestDTO;
use App\Entity\AdminInvitation;
use App\Entity\User;
use App\Repository\AdminInvitationRepository;
use App\Repository\UserRepository;
use App\Service\AuthService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AuthServiceTest extends TestCase
{
    private EntityManagerInterface&MockObject $em;
    private UserRepository&MockObject $userRepository;
    private AdminInvitationRepository&MockObject $invitationRepository;
    private UserPasswordHasherInterface&MockObject $passwordHasher;
    private AuthService $authService;

    protected function setUp(): void
    {
        $this->em = $this->createMock(EntityManagerInterface::class);
        $this->userRepository = $this->createMock(UserRepository::class);
        $this->invitationRepository = $this->createMock(AdminInvitationRepository::class);
        $this->passwordHasher = $this->createMock(UserPasswordHasherInterface::class);

        $this->em->method('getRepository')->with(User::class)->willReturn($this->userRepository);

        $this->authService = new AuthService(
            $this->em,
            $this->passwordHasher,
            $this->invitationRepository
        );
    }

    public function testFirstRegistrationBecomesBootstrapAdmin(): void
    {
        $this->userRepository->method('findOneBy')->willReturn(null);
        $this->userRepository->method('count')->willReturn(0);

        $this->passwordHasher->expects($this->once())->method('hashPassword');

        $user = $this->authService->register(new RegisterRequestDTO('admin@example.com', 'password123'));

        $this->assertSame('admin@example.com', $user->getEmail());
        $this->assertContains('ROLE_ADMIN', $user->getRoles());
    }

    public function testSecondRegistrationWithoutInviteIsRejected(): void
    {
        $this->userRepository->method('findOneBy')->willReturn(null);
        $this->userRepository->method('count')->willReturn(1);

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('Registrierung ist nur mit einem Einladungslink eines Administrators möglich.');

        $this->authService->register(new RegisterRequestDTO('neu@example.com', 'password123'), null);
    }

    public function testSecondRegistrationWithExpiredInviteIsRejected(): void
    {
        $this->userRepository->method('findOneBy')->willReturn(null);
        $this->userRepository->method('count')->willReturn(1);

        $expired = new AdminInvitation();
        $expired->setEmail('neu@example.com')
            ->setTokenHash(hash('sha256', 'expired-token'))
            ->setExpiresAt(new \DateTimeImmutable('-1 day'));

        $this->invitationRepository->method('findUsableByToken')->willReturn(null);

        $this->expectException(AccessDeniedHttpException::class);
        $this->expectExceptionMessage('Einladungslink ist ungültig oder abgelaufen.');

        $this->authService->register(new RegisterRequestDTO('neu@example.com', 'password123'), 'expired-token');
    }

    public function testRegistrationWithValidInviteCreatesAdminAndMarksInvitationUsed(): void
    {
        $this->userRepository->method('findOneBy')->willReturn(null);
        $this->userRepository->method('count')->willReturn(1);

        $invitation = new AdminInvitation();
        $invitation->setEmail('neu@example.com')
            ->setTokenHash(hash('sha256', 'valid-token'))
            ->setExpiresAt(new \DateTimeImmutable('+1 day'));

        $this->invitationRepository->method('findUsableByToken')->willReturn($invitation);

        $user = $this->authService->register(new RegisterRequestDTO('neu@example.com', 'password123'), 'valid-token');

        $this->assertSame('neu@example.com', $user->getEmail());
        $this->assertContains('ROLE_ADMIN', $user->getRoles());
        $this->assertNotNull($invitation->getUsedAt());
    }

    public function testRegistrationWithForeignInviteEmailIsRejected(): void
    {
        $this->userRepository->method('findOneBy')->willReturn(null);
        $this->userRepository->method('count')->willReturn(1);

        $invitation = new AdminInvitation();
        $invitation->setEmail(' eingelagt@example.com ')
            ->setTokenHash(hash('sha256', 'valid-token'))
            ->setExpiresAt(new \DateTimeImmutable('+1 day'));

        $this->invitationRepository->method('findUsableByToken')->willReturn($invitation);

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('Die Einladung gilt für eine andere E-Mail-Adresse.');

        $this->authService->register(new RegisterRequestDTO('other@example.com', 'password123'), 'valid-token');
    }

    public function testRegisterFailsForExistingUser(): void
    {
        $this->userRepository->method('findOneBy')->willReturn(new User());

        $this->expectException(BadRequestHttpException::class);
        $this->expectExceptionMessage('E-Mail ist bereits registriert.');

        $this->authService->register(new RegisterRequestDTO('existing@example.com', 'password123'));
    }
}
