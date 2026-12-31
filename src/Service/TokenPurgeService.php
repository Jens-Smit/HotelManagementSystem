<?php
declare(strict_types=1);

namespace App\Service;

use App\Repository\AdminInvitationRepository;
use App\Repository\GuestAccessTokenRepository;

/**
 * Löscht abgelaufene Gäste-Zugangstokens sowie verbrauchte oder abgelaufene
 * Admin-Einladungen. Wird vom Command (app:purge-tokens) und vom täglichen
 * Request-Lauf ohne Cron-Job genutzt.
 */
class TokenPurgeService
{
    public function __construct(
        private GuestAccessTokenRepository $guestAccessTokenRepository,
        private AdminInvitationRepository $adminInvitationRepository,
    ) {}

    /**
     * @return array{guest_tokens: int, invitations: int}
     */
    public function purge(): array
    {
        $now = new \DateTimeImmutable();

        return [
            'guest_tokens' => $this->guestAccessTokenRepository->deleteExpired($now),
            'invitations' => $this->adminInvitationRepository->deleteExpired($now),
        ];
    }
}
