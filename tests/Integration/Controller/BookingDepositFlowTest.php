<?php
declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Entity\Booking;
use App\Entity\Room;
use App\Entity\User;
use App\Enum\PaymentType;
use App\Repository\PaymentRepository;
use App\Service\ICalSyncService;
use App\Service\SettingsService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * End-to-End: Website-Buchung mit aktivierter Anzahlungspflicht.
 * Buchung steht auf "wartet auf Zahlung", Anzahlungsrechnung wird angelegt,
 * die Anforderungs-E-Mail versendet und die Zahlungsinfo im Web angezeigt.
 */
class BookingDepositFlowTest extends WebTestCase
{
    private $client;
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

        $icalMock = $this->createMock(ICalSyncService::class);
        $icalMock->method('checkAvailability')->willReturn(true);
        static::getContainer()->set(ICalSyncService::class, $icalMock);

        $this->createAndLoginTestUser();
        $this->client->enableProfiler();
    }

    public function testBookingWaitsForPaymentWhenDepositEnabled(): void
    {
        $settings = $this->getSettings();
        $settings->set(SettingsService::KEY_PAYMENT_DEPOSIT_ENABLED, 'on');
        $settings->set(SettingsService::KEY_PAYMENT_DEPOSIT_PERCENT, '30');
        $settings->set(SettingsService::KEY_PAYMENT_DEADLINE_DAYS, '7');
        $settings->set(SettingsService::KEY_PAYMENT_BANK_DETAILS, 'IBAN: DE00 1234 5678');

        $room = $this->createTestRoom();

        $this->client->request('POST', '/api/bookings', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2030-06-05',
            'end_date' => '2030-06-10',
            'guest_name' => 'Test Guest',
            'guest_email' => 'test@example.com',
            'guest_phone' => '+49123456789',
        ]));

        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertTrue($response['success']);

        $payment = $response['details']['payment'] ?? null;
        $this->assertNotNull($payment, 'Die Zahlungsinfo muss in der Web-Antwort enthalten sein.');
        $this->assertSame('wait_for_pay', $payment['status']);
        $this->assertEquals(150.0, $payment['deposit_amount']);
        $this->assertSame(30, $payment['deposit_percent']);
        $this->assertEquals(350.0, $payment['remaining_amount']);
        $this->assertStringContainsString('DE00 1234 5678', $payment['bank_details']);

        /** @var Booking $booking */
        $booking = $this->entityManager->getRepository(Booking::class)->findOneBy(['bookingHash' => $response['booking_hash']]);
        $this->assertSame('wait_for_pay', $booking->getStatus());
        $this->assertSame('wait_for_pay', $booking->getPaymentStatus());
        $this->assertEquals(150.0, (float) $booking->getDepositAmount());
        $this->assertSame((new \DateTime('+7 days'))->format('Y-m-d'), $booking->getDepositDueDate()->format('Y-m-d'));

        // Anzahlungsrechnung automatisch angelegt
        /** @var PaymentRepository $paymentRepository */
        $paymentRepository = $this->client->getContainer()->get(PaymentRepository::class);
        $invoice = $paymentRepository->findOneByBookingAndType($booking, PaymentType::DEPOSIT);
        $this->assertNotNull($invoice);
        $this->assertSame('open', $invoice->getStatus());
    }

    public function testBookingIsConfirmedWhenDepositDisabled(): void
    {
        $this->getSettings()->set(SettingsService::KEY_PAYMENT_DEPOSIT_ENABLED, 'off');

        $room = $this->createTestRoom();

        $this->client->request('POST', '/api/bookings', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2030-06-05',
            'end_date' => '2030-06-10',
            'guest_name' => 'Test Guest',
            'guest_email' => 'test@example.com',
            'guest_phone' => '+49123456789',
        ]));

        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertTrue($response['success']);
        $this->assertArrayNotHasKey('payment', $response['details']);

        /** @var Booking $booking */
        $booking = $this->entityManager->getRepository(Booking::class)->findOneBy(['bookingHash' => $response['booking_hash']]);
        $this->assertSame('confirmed', $booking->getStatus());
        $this->assertSame('none', $booking->getPaymentStatus());
    }

    public function testDepositRequestEmailIsSentAfterBooking(): void
    {
        $settings = $this->getSettings();
        $settings->set(SettingsService::KEY_PAYMENT_DEPOSIT_ENABLED, 'on');
        $settings->set(SettingsService::KEY_PAYMENT_BANK_DETAILS, 'IBAN: DE00 1234 5678');

        $room = $this->createTestRoom();

        $this->client->request('POST', '/api/bookings', [], [], ['CONTENT_TYPE' => 'application/json'], json_encode([
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2030-06-05',
            'end_date' => '2030-06-10',
            'guest_name' => 'Test Guest',
            'guest_email' => 'test@example.com',
            'guest_phone' => '+49123456789',
        ]));

        $response = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertTrue($response['success']);

        $mailCollector = $this->client->getProfile()->getCollector('mailer');
        $messages = $mailCollector->getEvents()->getMessages();
        $this->assertCount(1, $messages);
        $this->assertSame('test@example.com', $messages[0]->getTo()[0]->getAddress());
        $this->assertStringContainsString('Anzahlung', $messages[0]->getSubject());
        $body = (string) $messages[0]->getHtmlBody();
        $this->assertStringContainsString('Test Guest', $body);
        $this->assertStringContainsString('DE00 1234 5678', $body);
    }

    private function getSettings(): SettingsService
    {
        return $this->client->getContainer()->get(SettingsService::class);
    }

    private function createTestRoom(): Room
    {
        $room = new Room();
        $room->setName('Test Room');
        $room->setSlug('test-room-' . substr(bin2hex(random_bytes(4)), 0, 8));
        $room->setCapacity(2);
        $room->setBasePrice('100.00');
        $room->setIsActive(true);
        $this->entityManager->persist($room);
        $this->entityManager->flush();

        return $room;
    }

    private function createAndLoginTestUser(): void
    {
        /** @var UserPasswordHasherInterface $passwordHasher */
        $passwordHasher = $this->client->getContainer()->get(UserPasswordHasherInterface::class);

        $user = new User();
        $user->setEmail('testuser@example.com');
        $user->setPassword($passwordHasher->hashPassword($user, 'password123'));
        $this->entityManager->persist($user);
        $this->entityManager->flush();

        $this->client->request('POST', '/api/login', [], [],
            ['CONTENT_TYPE' => 'application/json'],
            json_encode(['email' => 'testuser@example.com', 'password' => 'password123'])
        );

        foreach ($this->client->getResponse()->headers->all('Set-Cookie') as $header) {
            if (str_starts_with($header, 'BEARER=')) {
                $value = explode(';', explode('=', $header, 2)[1], 2)[0];
                $this->client->getCookieJar()->set(new \Symfony\Component\BrowserKit\Cookie(
                    'BEARER',
                    $value,
                    null,
                    '/',
                    $this->client->getRequest()->getHost(),
                    false,
                    true
                ));
                break;
            }
        }
    }
}
