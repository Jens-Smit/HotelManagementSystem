<?php
declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Booking;
use App\Entity\Room;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Cookie as HttpFoundationCookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class AdminControllerTest extends WebTestCase
{
    private ?KernelBrowser $client = null;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();

        /** @var EntityManagerInterface $em */
        $em = $this->client->getContainer()->get('doctrine')->getManager();
        $metadatas = $em->getMetadataFactory()->getAllMetadata();
        if (!empty($metadatas)) {
            $schemaTool = new SchemaTool($em);
            $schemaTool->dropSchema($metadatas);
            $schemaTool->createSchema($metadatas);
        }
    }

    protected function tearDown(): void
    {
        $this->client = null;
        self::ensureKernelShutdown();
        parent::tearDown();
    }

    public function testAnonymousCannotAccessAdminApi(): void
    {
        $this->client->request('GET', '/api/admin/bookings');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testMeEndpointReturns401WhenNotLoggedIn(): void
    {
        $this->client->request('GET', '/api/me');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testNonAdminIsForbidden(): void
    {
        $user = $this->createUser('user@example.com', 'password123', []);
        $this->authenticateWithToken($user);

        $this->client->request('GET', '/api/admin/bookings');
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testMeReturnsCurrentUser(): void
    {
        $user = $this->createUser('user@example.com', 'password123', []);
        $this->authenticateWithToken($user);

        $this->client->request('GET', '/api/me');
        $this->assertResponseIsSuccessful();

        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertSame('user@example.com', $data['user']['email']);
        $this->assertContains('ROLE_USER', $data['user']['roles']);
        $this->assertNotContains('ROLE_ADMIN', $data['user']['roles']);
    }

    public function testAdminCanListBookingsAndChangeStatus(): void
    {
        [$room, $booking] = $this->createRoomAndBooking();
        $this->createUser('admin@example.com', 'password123', ['ROLE_ADMIN']);
        $this->loginUser('admin@example.com', 'password123');

        $this->client->request('GET', '/api/admin/bookings');
        $this->assertResponseIsSuccessful();
        $data = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertCount(1, $data['data']);
        $this->assertSame('pending', $data['data'][0]['status']);
        $this->assertSame($room->getId()->toRfc4122(), $data['data'][0]['room']['id']);

        $bookingId = $data['data'][0]['id'];

        $this->client->request('PATCH', "/api/admin/bookings/{$bookingId}/status", [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['status' => 'confirmed'])
        );
        $this->assertResponseIsSuccessful();
        $updated = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertTrue($updated['success']);
        $this->assertSame('confirmed', $updated['data']['status']);

        // Ungültiger Status wird abgelehnt
        $this->client->request('PATCH', "/api/admin/bookings/{$bookingId}/status", [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['status' => 'bogus'])
        );
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testAdminCanListAndUpdateRooms(): void
    {
        [$room] = $this->createRoomAndBooking();
        $this->createUser('admin@example.com', 'password123', ['ROLE_ADMIN']);
        $this->loginUser('admin@example.com', 'password123');

        $this->client->request('GET', '/api/admin/rooms');
        $this->assertResponseIsSuccessful();
        $rooms = json_decode($this->client->getResponse()->getContent(), true)['data'];
        $this->assertCount(1, $rooms);
        $this->assertTrue($rooms[0]['isActive']);

        $roomId = $room->getId()->toRfc4122();

        // Preis aktualisieren und deaktivieren
        $this->client->request('PATCH', "/api/admin/rooms/{$roomId}", [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['basePrice' => '149.00', 'isActive' => false])
        );
        $this->assertResponseIsSuccessful();
        $updated = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertSame('149.00', $updated['data']['basePrice']);
        $this->assertFalse($updated['data']['isActive']);

        // Ungültiger Preis wird abgelehnt
        $this->client->request('PATCH', "/api/admin/rooms/{$roomId}", [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['basePrice' => 'abc'])
        );
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    /**
     * @param string[] $roles
     */
    private function createUser(string $email, string $password, array $roles): User
    {
        /** @var EntityManagerInterface $em */
        $em = $this->client->getContainer()->get('doctrine')->getManager();
        /** @var UserPasswordHasherInterface $hasher */
        $hasher = $this->client->getContainer()->get(UserPasswordHasherInterface::class);

        $user = new User();
        $user->setEmail($email);
        $user->setPassword($hasher->hashPassword($user, $password));
        if ($roles) {
            $user->setRoles($roles);
        }
        $em->persist($user);
        $em->flush();

        return $user;
    }

    /**
     * Setzt einen gültigen Bearer-Token-Cookie für einen Benutzer,
     * ohne den Passwort-Login (der nur Admins offensteht) zu nutzen.
     */
    private function authenticateWithToken(User $user): void
    {
        /** @var \Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface $jwtManager */
        $jwtManager = $this->client->getContainer()->get(\Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface::class);
        $token = $jwtManager->create($user);

        $this->client->getCookieJar()->set(new Cookie(
            'BEARER',
            $token,
            null,
            '/',
            'localhost',
            false,
            true
        ));
    }

    private function loginUser(string $email, string $password): void
    {
        $this->client->request('POST', '/api/login', [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['email' => $email, 'password' => $password])
        );

        $response = $this->client->getResponse();
        $this->assertSame(Response::HTTP_OK, $response->getStatusCode(),
            'Der Login-Helper ist fehlgeschlagen: ' . $response->getContent());

        foreach ($response->headers->all('Set-Cookie') as $header) {
            $cookie = HttpFoundationCookie::fromString($header);
            if ('BEARER' === $cookie->getName()) {
                $domain = $cookie->getDomain() ?: $this->client->getRequest()->getHost();
                $path = $cookie->getPath() ?: '/';
                $this->client->getCookieJar()->set(new Cookie(
                    $cookie->getName(),
                    $cookie->getValue(),
                    $cookie->getExpiresTime() ? (string) $cookie->getExpiresTime() : null,
                    $path,
                    $domain,
                    $cookie->isSecure(),
                    $cookie->isHttpOnly()
                ));
                break;
            }
        }
    }

    /**
     * @return array{0: Room, 1: Booking}
     */
    private function createRoomAndBooking(): array
    {
        /** @var EntityManagerInterface $em */
        $em = $this->client->getContainer()->get('doctrine')->getManager();

        $room = new Room();
        $room->setName('Wohnung Hafenblick');
        $room->setSlug('wohnung-hafenblick');
        $room->setCapacity(4);
        $room->setBasePrice('135.00');
        $room->setCleaningFee('65.00');
        $room->setShortDescription('Helle Wohnung mit Loggia');
        $room->setDescription('Ausführliche Beschreibung');
        $room->setSizeSqm(62);
        $em->persist($room);

        $booking = new Booking();
        $booking->setRoom($room);
        $booking->setStartDate(new \DateTime('2031-03-01'));
        $booking->setEndDate(new \DateTime('2031-03-05'));
        $booking->setGuestName('Max Mustermann');
        $booking->setGuestEmail('max@example.com');
        $booking->setGuestPhone('+49170123456');
        $booking->setTotalPrice('605.00');
        $booking->setSource('website');
        $booking->setStatus('pending');
        $booking->setBookingHash('testhash123');
        $em->persist($booking);

        $em->flush();

        return [$room, $booking];
    }
}
