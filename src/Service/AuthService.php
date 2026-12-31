<?php
namespace App\Service;

use App\DTO\RegisterRequestDTO;
use App\Entity\AdminInvitation;
use App\Entity\User;
use App\Repository\AdminInvitationRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Registrierung mit Einladungspflicht:
 * - Gibt es noch keinen Benutzer, wird der erste Registrierte Bootstrap-Admin.
 * - Danach ist eine Registrierung ausschließlich mit gültigem
 *   Einladungslink eines Admins möglich (erneut mit Admin-Rolle).
 */
class AuthService
{
    private EntityManagerInterface $em;
    private UserPasswordHasherInterface $passwordHasher;
    private AdminInvitationRepository $invitationRepository;
    private ?string $setupToken;

    public function __construct(
        EntityManagerInterface $em,
        UserPasswordHasherInterface $passwordHasher,
        AdminInvitationRepository $invitationRepository,
        ?string $setupToken = null
    ) {
        $this->em = $em;
        $this->passwordHasher = $passwordHasher;
        $this->invitationRepository = $invitationRepository;
        $this->setupToken = $setupToken !== '' ? $setupToken : null;
    }

    public function register(RegisterRequestDTO $dto, ?string $inviteToken = null): User
    {
        $email = trim(strtolower($dto->email));

        $userRepo = $this->em->getRepository(User::class);
        $existingUser = $userRepo->findOneBy(['email' => $email]);

        if ($existingUser) {
            throw new BadRequestHttpException('E-Mail ist bereits registriert.');
        }

        $isFirstUser = $userRepo->count([]) === 0;

        if ($isFirstUser && $this->setupToken !== null) {
            if ($inviteToken === null || $inviteToken === '' || !hash_equals($this->setupToken, $inviteToken)) {
                throw new AccessDeniedHttpException('Die erste Registrierung erfordert einen gültigen Setup-Token (SETUP_TOKEN).');
            }
        }

        $invitation = null;
        if (!$isFirstUser) {
            if ($inviteToken === null || $inviteToken === '') {
                throw new AccessDeniedHttpException('Registrierung ist nur mit einem Einladungslink eines Administrators möglich.');
            }

            $invitation = $this->invitationRepository->findUsableByToken($inviteToken);
            if ($invitation === null) {
                throw new AccessDeniedHttpException('Einladungslink ist ungültig oder abgelaufen.');
            }

            if (strtolower($invitation->getEmail()) !== $email) {
                throw new BadRequestHttpException('Die Einladung gilt für eine andere E-Mail-Adresse.');
            }
        }

        $user = new User();
        $user->setEmail($email);
        $hashedPassword = $this->passwordHasher->hashPassword($user, $dto->password);
        $user->setPassword($hashedPassword);
        $user->setRoles(['ROLE_ADMIN']);

        $this->em->persist($user);

        if ($invitation instanceof AdminInvitation) {
            $invitation->setUsedAt(new \DateTimeImmutable());
            $this->em->persist($invitation);
        }

        $this->em->flush();

        return $user;
    }
}
