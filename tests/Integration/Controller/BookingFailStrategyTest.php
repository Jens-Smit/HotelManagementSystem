<?php
declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\Room;
use App\Entity\Setting;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Fail-Strategie bei iCal-Prüffehlern (BOOKING_FAIL_STRATEGY closed/open).
 *
 * Der HTTP-Mock (IcalMockResponseFactory) liefert für URLs mit "error"
 * HTTP 500, so dass der iCal-Check real fehlschlägt.
 */
class BookingFailStrategyTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void
    {
        self::ensureKernelShutdown();
        $this->client = static::createClient();
        $this->entityManager = $this->client->getContainer()->get('doctrine')->getManager();

        $schemaTool = new SchemaTool($this->entityManager);
        $metadatas = $this->entityManager->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadatas);
        $schemaTool->createSchema($metadatas);

        $this->createAndLoginTestUser();
    }

    public function testClosedStrategyRejectsBookingWhenIcalCheckFails(): void
    {
        $room = $this->createTestRoom();
        $this->setFailStrategy('closed');

        $this->client->request('POST', '/api/bookings', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2030-06-05',
            'end_date' => '2030-06-10',
            'guest_name' => 'Max Mustermann',
            'guest_email' => 'max@example.com',
        ]));

        $this->assertResponseStatusCodeSame(503);

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertFalse($data['success']);
        $this->assertSame('EXTERNAL_CHECK_FAILED', $data['error']);
    }

    public function testOpenStrategyAllowsBookingWhenIcalCheckFails(): void
    {
        $room = $this->createTestRoom();
        $this->setFailStrategy('open');

        $this->client->request('POST', '/api/bookings', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2030-06-05',
            'end_date' => '2030-06-10',
            'guest_name' => 'Max Mustermann',
            'guest_email' => 'max@example.com',
        ]));

        $this->assertResponseStatusCodeSame(201);

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertTrue($data['success']);
        $this->assertNotEmpty($data['booking_hash']);
    }

    public function testAvailabilityClosedStrategyReportsUnavailableOnCheckFailure(): void
    {
        $room = $this->createTestRoom();
        $this->setFailStrategy('closed');

        $this->client->request('GET', sprintf(
            '/api/rooms/%s/availability?start_date=2030-06-05&end_date=2030-06-10&real_time=1',
            $room->getId()->toRfc4122()
        ));

        $this->assertResponseIsSuccessful();

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertFalse($data['available']);
        $this->assertSame('check_failed', $data['conflict_reason']);
    }

    public function testAvailabilityOpenStrategyRemainsAvailableOnCheckFailure(): void
    {
        $room = $this->createTestRoom();
        $this->setFailStrategy('open');

        $this->client->request('GET', sprintf(
            '/api/rooms/%s/availability?start_date=2030-06-05&end_date=2030-06-10&real_time=1',
            $room->getId()->toRfc4122()
        ));

        $this->assertResponseIsSuccessful();

        $data = json_decode((string) $this->client->getResponse()->getContent(), true);
        $this->assertTrue($data['available']);
        $this->assertContains('booking_com_ical_failed', $data['checks_performed']);
    }

    private function setFailStrategy(string $strategy): void
    {
        $setting = new Setting();
        $setting->setSettingKey('BOOKING_FAIL_STRATEGY');
        $setting->setSettingValue($strategy);
        $this->entityManager->persist($setting);
        $this->entityManager->flush();
    }

    private function createTestRoom(): Room
    {
        $room = new Room();
        $room->setName('Fehlerfeed-Wohnung');
        $room->setSlug('fehlerfeed-' . uniqid());
        $room->setCapacity(2);
        $room->setBasePrice('100.00');
        $room->setIsActive(true);
        $room->setIcalUrlBooking('https://error.example.com/feed.ics');

        $this->entityManager->persist($room);
        $this->entityManager->flush();

        return $room;
    }

    private function createAndLoginTestUser(): void
    {
        $passwordHasher = $this->client->getContainer()->get(UserPasswordHasherInterface::class);

        $user = new User();
        $user->setEmail('failstrategy@example.com');
        $user->setRoles(['ROLE_ADMIN']);
        $user->setPassword($passwordHasher->hashPassword($user, 'password123'));

        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->client->request('POST', '/api/login', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'email' => 'failstrategy@example.com',
            'password' => 'password123',
        ]));

        $setCookieHeaders = $this->client->getResponse()->headers->all('Set-Cookie');
        foreach ($setCookieHeaders as $header) {
            if (str_starts_with($header, 'BEARER=')) {
                $parts = explode(';', $header);
                $cookieParts = explode('=', $parts[0], 2);
                $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie(
                    $cookieParts[0],
                    $cookieParts[1],
                    null,
                    '/',
                    $this->client->getRequest()->getHost(),
                    false,
                    true,
                    false,
                    'lax'
                ));
                break;
            }
        }
    }

    protected function tearDown(): void
    {
        self::ensureKernelShutdown();
        parent::tearDown();
    }
}
