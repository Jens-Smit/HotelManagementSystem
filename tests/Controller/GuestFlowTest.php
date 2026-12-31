<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\AdminInvitation;
use App\Entity\GuestAccessToken;
use App\Entity\User;
use App\Repository\GuestAccessTokenRepository;
use Symfony\Component\HttpFoundation\Response;

/**
 * End-to-End-Prüfung von Registrierung (Bootstrap-Admin + Einladungspflicht),
 * Admin-Login, Gäste-Magic-Link und Storno im Gäste-Bereich.
 */
class GuestFlowTest extends AdminApiTestCase
{
    public function testFirstRegistrationCreatesBootstrapAdmin(): void
    {
        $this->requestJson('POST', '/api/register', [
            'email' => 'admin@example.com',
            'password' => 'password123',
        ]);

        $this->assertSame(Response::HTTP_CREATED, $this->client->getResponse()->getStatusCode());

        $user = $this->client->getContainer()->get('doctrine')->getRepository(User::class)
            ->findOneBy(['email' => 'admin@example.com']);

        $this->assertNotNull($user);
        $this->assertContains('ROLE_ADMIN', $user->getRoles());
    }

    public function testRegistrationWithoutInviteIsRejectedWhenUsersExist(): void
    {
        $this->createUser('admin@example.com', 'password123', ['ROLE_ADMIN']);

        $this->requestJson('POST', '/api/register', [
            'email' => 'neu@example.com',
            'password' => 'password123',
        ]);

        $this->assertSame(Response::HTTP_FORBIDDEN, $this->client->getResponse()->getStatusCode());
    }

    public function testRegistrationWithValidInviteCreatesAdmin(): void
    {
        $admin = $this->createUser('admin@example.com', 'password123', ['ROLE_ADMIN']);

        $em = $this->client->getContainer()->get('doctrine')->getManager();
        $invitation = new AdminInvitation();
        $invitation->setEmail('neu@example.com')
            ->setTokenHash(hash('sha256', 'invite-token'))
            ->setExpiresAt(new \DateTimeImmutable('+1 day'))
            ->setInvitedBy($admin);
        $em->persist($invitation);
        $em->flush();

        $this->requestJson('POST', '/api/register', [
            'email' => 'neu@example.com',
            'password' => 'password123',
            'inviteToken' => 'invite-token',
        ]);

        $this->assertSame(Response::HTTP_CREATED, $this->client->getResponse()->getStatusCode());

        $user = $this->client->getContainer()->get('doctrine')->getRepository(User::class)
            ->findOneBy(['email' => 'neu@example.com']);

        $this->assertNotNull($user);
        $this->assertContains('ROLE_ADMIN', $user->getRoles());
        $this->assertNotNull($invitation->getUsedAt());
    }

    public function testRegistrationWithExpiredInviteIsRejected(): void
    {
        $this->createUser('admin@example.com', 'password123', ['ROLE_ADMIN']);

        $em = $this->client->getContainer()->get('doctrine')->getManager();
        $invitation = new AdminInvitation();
        $invitation->setEmail('neu@example.com')
            ->setTokenHash(hash('sha256', 'expired-token'))
            ->setExpiresAt(new \DateTimeImmutable('-1 day'));
        $em->persist($invitation);
        $em->flush();

        $this->requestJson('POST', '/api/register', [
            'email' => 'neu@example.com',
            'password' => 'password123',
            'inviteToken' => 'expired-token',
        ]);

        $this->assertSame(Response::HTTP_FORBIDDEN, $this->client->getResponse()->getStatusCode());
    }

    public function testRegistrationWithForeignInviteEmailIsRejected(): void
    {
        $admin = $this->createUser('admin@example.com', 'password123', ['ROLE_ADMIN']);

        $em = $this->client->getContainer()->get('doctrine')->getManager();
        $invitation = new AdminInvitation();
        $invitation->setEmail('neu@example.com')
            ->setTokenHash(hash('sha256', 'invite-token'))
            ->setExpiresAt(new \DateTimeImmutable('+1 day'))
            ->setInvitedBy($admin);
        $em->persist($invitation);
        $em->flush();

        $this->requestJson('POST', '/api/register', [
            'email' => 'other@example.com',
            'password' => 'password123',
            'inviteToken' => 'invite-token',
        ]);

        $this->assertSame(Response::HTTP_BAD_REQUEST, $this->client->getResponse()->getStatusCode());
    }

    public function testNonAdminPasswordLoginIsRejected(): void
    {
        $this->createUser('gast@example.com', 'password123', []);

        $this->requestJson('POST', '/api/login', [
            'email' => 'gast@example.com',
            'password' => 'password123',
        ]);

        $this->assertSame(Response::HTTP_FORBIDDEN, $this->client->getResponse()->getStatusCode());
    }

    public function testAdminPasswordLoginStillWorks(): void
    {
        $this->createUser('admin@example.com', 'password123', ['ROLE_ADMIN']);

        $this->requestJson('POST', '/api/login', [
            'email' => 'admin@example.com',
            'password' => 'password123',
        ]);

        $this->assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());
    }

    public function testMagicLinkWithoutTripCreatesNoTokenAndSendsNoMail(): void
    {
        $this->createRoom();

        $this->requestJson('POST', '/api/guest/magic-link', ['email' => 'gast@example.com']);

        $this->assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());

        /** @var GuestAccessTokenRepository $tokenRepository */
        $tokenRepository = $this->client->getContainer()->get('doctrine')->getRepository(GuestAccessToken::class);
        $this->assertCount(0, $tokenRepository->findAll());
    }

    public function testMagicLinkWithPastTripCreatesNoToken(): void
    {
        $room = $this->createRoom();
        $this->createBooking($room, '-10 days', '-5 days');

        $this->requestJson('POST', '/api/guest/magic-link', ['email' => 'gast@example.com']);

        $this->assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());

        /** @var GuestAccessTokenRepository $tokenRepository */
        $tokenRepository = $this->client->getContainer()->get('doctrine')->getRepository(GuestAccessToken::class);
        $this->assertCount(0, $tokenRepository->findAll());
    }

    public function testMagicLinkWithCancelledTripCreatesNoToken(): void
    {
        $room = $this->createRoom();
        $this->createBooking($room, '+5 days', '+10 days', 'cancelled');

        $this->requestJson('POST', '/api/guest/magic-link', ['email' => 'gast@example.com']);

        /** @var GuestAccessTokenRepository $tokenRepository */
        $tokenRepository = $this->client->getContainer()->get('doctrine')->getRepository(GuestAccessToken::class);
        $this->assertCount(0, $tokenRepository->findAll());
    }

    public function testMagicLinkWithOngoingTripCreatesToken(): void
    {
        $room = $this->createRoom();
        $this->createBooking($room, '-2 days', '+3 days');

        $this->requestJson('POST', '/api/guest/magic-link', ['email' => 'gast@example.com']);

        $this->assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());

        /** @var GuestAccessTokenRepository $tokenRepository */
        $tokenRepository = $this->client->getContainer()->get('doctrine')->getRepository(GuestAccessToken::class);
        $tokens = $tokenRepository->findAll();

        $this->assertCount(1, $tokens);
        $this->assertSame('gast@example.com', $tokens[0]->getGuestEmail());
        $this->assertTrue($tokens[0]->isValid());
    }

    public function testGuestBookingsWithValidToken(): void
    {
        $room = $this->createRoom();
        $booking = $this->createBooking($room, '+5 days', '+10 days');

        $token = $this->createGuestToken('gast@example.com');

        $this->client->request('GET', '/api/guest/bookings', [], [], [
            'HTTP_Authorization' => 'Guest ' . $token,
        ]);

        $this->assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());

        $data = $this->responseData()['data'] ?? [];
        $this->assertCount(1, $data);
        $this->assertSame($booking->getBookingHash(), $data[0]['reference']);
        $this->assertSame('confirmed', $data[0]['status']);
        $this->assertArrayHasKey('cancellationConditions', $data[0]);
        $this->assertArrayHasKey('documents', $data[0]);
    }

    public function testGuestBookingsWithInvalidTokenIsRejected(): void
    {
        $this->client->request('GET', '/api/guest/bookings', [], [], [
            'HTTP_Authorization' => 'Guest invalid-token',
        ]);

        $this->assertSame(Response::HTTP_FORBIDDEN, $this->client->getResponse()->getStatusCode());
    }

    public function testExpiredGuestTokenIsRejected(): void
    {
        $em = $this->client->getContainer()->get('doctrine')->getManager();

        $accessToken = new GuestAccessToken();
        $accessToken->setGuestEmail('gast@example.com')
            ->setTokenHash(hash('sha256', 'expired-token'))
            ->setExpiresAt(new \DateTimeImmutable('-1 minute'));
        $em->persist($accessToken);
        $em->flush();

        $this->client->request('GET', '/api/guest/bookings', [], [], [
            'HTTP_Authorization' => 'Guest expired-token',
        ]);

        $this->assertSame(Response::HTTP_FORBIDDEN, $this->client->getResponse()->getStatusCode());
    }

    public function testGuestCancelRequiresConfirmation(): void
    {
        $room = $this->createRoom();
        $booking = $this->createBooking($room, '+5 days', '+10 days');
        $token = $this->createGuestToken('gast@example.com');

        $this->client->request('POST', '/api/guest/bookings/' . $booking->getId() . '/cancel', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_Authorization' => 'Guest ' . $token,
        ], json_encode([]));

        $response = $this->client->getResponse();

        $this->assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        $this->assertSame('CONFIRMATION_REQUIRED', $this->responseData()['error']);
        $this->assertArrayHasKey('conditions', $this->responseData());
    }

    public function testGuestCancelWithConfirmationCancelsBooking(): void
    {
        $room = $this->createRoom();
        $booking = $this->createBooking($room, '+5 days', '+10 days');
        $token = $this->createGuestToken('gast@example.com');

        $this->client->request('POST', '/api/guest/bookings/' . $booking->getId() . '/cancel', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_Authorization' => 'Guest ' . $token,
        ], json_encode(['confirm' => true]));

        $this->assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());
        $this->assertArrayHasKey('cancellation', $this->responseData());

        $em = $this->client->getContainer()->get('doctrine')->getManager();
        $em->refresh($booking);

        $this->assertSame('cancelled', $booking->getStatus());
    }

    public function testGuestCannotAccessForeignBooking(): void
    {
        $room = $this->createRoom();
        $foreignBooking = $this->createBooking($room, '+5 days', '+10 days');
        $foreignBooking->setGuestEmail('other@example.com');
        $this->client->getContainer()->get('doctrine')->getManager()->flush();

        $token = $this->createGuestToken('gast@example.com');

        $this->client->request('POST', '/api/guest/bookings/' . $foreignBooking->getId() . '/cancel', [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_Authorization' => 'Guest ' . $token,
        ], json_encode(['confirm' => true]));

        $this->assertSame(Response::HTTP_FORBIDDEN, $this->client->getResponse()->getStatusCode());
    }

    public function testCancellationConditionsEndpoint(): void
    {
        $room = $this->createRoom();
        $booking = $this->createBooking($room, '+5 days', '+10 days');
        $token = $this->createGuestToken('gast@example.com');

        $this->client->request('GET', '/api/guest/bookings/' . $booking->getId() . '/cancellation-conditions', [], [], [
            'HTTP_Authorization' => 'Guest ' . $token,
        ]);

        $this->assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());

        $data = $this->responseData()['data'];
        $this->assertSame(5, $data['daysUntilCheckIn']);
        $this->assertNotEmpty($data['tiers']);
        $this->assertGreaterThan(0, $data['applicable']['percent']);
        $this->assertGreaterThan(0, $data['applicable']['fee']);
    }

    public function testAdminInvitationApi(): void
    {
        $this->loginAdmin();

        $this->requestJson('POST', '/api/admin/invitations', ['email' => 'neu@example.com']);
        $this->assertSame(Response::HTTP_CREATED, $this->client->getResponse()->getStatusCode());

        $this->client->request('GET', '/api/admin/invitations');
        $this->assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());
        $list = $this->responseData()['data'] ?? [];
        $this->assertCount(1, $list);
        $this->assertSame('neu@example.com', $list[0]['email']);
        $this->assertSame('open', $list[0]['status']);

        $this->client->request('DELETE', '/api/admin/invitations/' . $list[0]['id']);
        $this->assertSame(Response::HTTP_OK, $this->client->getResponse()->getStatusCode());

        $this->client->request('GET', '/api/admin/invitations');
        $this->assertCount(0, $this->responseData()['data'] ?? []);
    }

    public function testAdminInvitationApiRejectsAnonymousAccess(): void
    {
        $this->client->request('GET', '/api/admin/invitations');

        $this->assertSame(Response::HTTP_UNAUTHORIZED, $this->client->getResponse()->getStatusCode());
    }

    private function createGuestToken(string $email): string
    {
        $token = bin2hex(random_bytes(32));

        $em = $this->client->getContainer()->get('doctrine')->getManager();
        $accessToken = new GuestAccessToken();
        $accessToken->setGuestEmail($email)
            ->setTokenHash(hash('sha256', $token))
            ->setExpiresAt(new \DateTimeImmutable('+15 minutes'));
        $em->persist($accessToken);
        $em->flush();

        return $token;
    }
}
