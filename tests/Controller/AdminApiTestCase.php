<?php
declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Booking;
use App\Entity\Room;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Cookie as HttpFoundationCookie;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

abstract class AdminApiTestCase extends WebTestCase
{
    protected KernelBrowser $client;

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
        self::ensureKernelShutdown();
        parent::tearDown();
    }

    protected function loginAdmin(): void
    {
        $this->createUser('admin@example.com', 'password123', ['ROLE_ADMIN']);
        $this->loginUser('admin@example.com', 'password123');
    }

    /**
     * @param string[] $roles
     */
    protected function createUser(string $email, string $password, array $roles): User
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

    protected function loginUser(string $email, string $password): void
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

    protected function requestJson(string $method, string $uri, array $data): void
    {
        $this->client->request($method, $uri, [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode($data)
        );
    }

    /**
     * Setzt einen gültigen Bearer-Token-Cookie für einen Benutzer,
     * ohne den Passwort-Login (der nur Admins offensteht) zu nutzen.
     */
    protected function authenticateWithToken(User $user): void
    {
        /** @var JWTTokenManagerInterface $jwtManager */
        $jwtManager = $this->client->getContainer()->get(JWTTokenManagerInterface::class);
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

    protected function responseData(): array
    {
        return json_decode($this->client->getResponse()->getContent(), true);
    }

    protected function createRoom(string $name = 'Wohnung Test', string $slug = 'wohnung-test', bool $active = true): Room
    {
        /** @var EntityManagerInterface $em */
        $em = $this->client->getContainer()->get('doctrine')->getManager();

        $room = new Room();
        $room->setName($name);
        $room->setSlug($slug);
        $room->setCapacity(4);
        $room->setBasePrice('100.00');
        $room->setCleaningFee('50.00');
        $room->setIsActive($active);
        $em->persist($room);
        $em->flush();

        return $room;
    }

    protected function createBooking(Room $room, string $start, string $end, string $status = 'confirmed', ?int $guestCount = null): Booking
    {
        /** @var EntityManagerInterface $em */
        $em = $this->client->getContainer()->get('doctrine')->getManager();

        $booking = new Booking();
        $booking->setRoom($room);
        $booking->setStartDate(new \DateTime($start));
        $booking->setEndDate(new \DateTime($end));
        $booking->setGuestName('Testgast');
        $booking->setGuestEmail('gast@example.com');
        $booking->setGuestCount($guestCount);
        $booking->setTotalPrice('400.00');
        $booking->setSource('website');
        $booking->setStatus($status);
        $booking->setBookingHash(bin2hex(random_bytes(16)));
        $em->persist($booking);
        $em->flush();

        return $booking;
    }
}
