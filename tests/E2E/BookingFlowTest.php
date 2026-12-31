<?php
declare(strict_types=1);

namespace App\Tests\E2E;

use App\Entity\Booking;
use App\Entity\Room;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Component\Panther\Client;
use Symfony\Component\Panther\PantherTestCase;

/**
 * Browser-E2E-Test für den echten Buchungsflow der Website (Tailwind + Vanilla JS).
 * Läuft nicht im Standard-PHPUnit-Lauf, sondern separat via:
 *   php bin/phpunit -c phpunit.e2e.xml
 * Benötigt Chrome/Chromium + ChromeDriver (siehe .github/workflows/tests.yml).
 */
class BookingFlowTest extends PantherTestCase
{
    private const CHECK_IN = '2031-03-01';
    private const CHECK_OUT = '2031-03-05'; // 4 Nächte

    protected function setUp(): void
    {
        $em = $this->bootEntityManagerWithFreshSchema();

        $room = new Room();
        $room->setName('Wohnung Hafenblick');
        $room->setSlug('wohnung-hafenblick');
        $room->setCapacity(4);
        $room->setBasePrice('135.00');
        $room->setCleaningFee('65.00');
        $room->setShortDescription('Helle Wohnung mit Loggia');
        $room->setDescription('Ausführliche Beschreibung');
        $room->setAmenities(['62 m²', 'Loggia']);
        $room->setFeatures(['WLAN', 'Küche']);
        $room->setImages(['https://example.com/1.jpg']);
        $room->setSizeSqm(62);
        $room->setFloor('1. Obergeschoss');
        $room->setIsActive(true);
        $em->persist($room);
        $em->flush();
    }

    public function testVisitorCanCheckAvailabilityAndBookApartment(): void
    {
        $client = self::createPantherClient();
        $client->request('GET', '/');

        // Die Wohnungen werden per Fetch von /api/rooms geladen und gerendert
        $client->waitForVisibility('#rooms-container article');
        $this->assertStringContainsString(
            'Wohnung Hafenblick',
            $client->getCrawler()->filter('#rooms-container')->text()
        );

        $this->fillStayDates($client);
        $this->clickButton($client, 'check-submit-btn');

        $client->waitForElementToContain('#availability-result', 'ist verfügbar!');
        $client->waitForVisibility('#booking-form');

        $availability = $client->getCrawler()->filter('#availability-result')->text();
        $this->assertStringContainsString('605', $availability, '4 Nächte × 135 € + 65 € Endreinigung');

        $client->getWebDriver()->executeScript(
            'document.getElementById("guest-firstname").value = "Anna";'
            .'document.getElementById("guest-lastname").value = "Bergmann";'
            .'document.getElementById("guest-email").value = "anna@example.com";'
            .'document.getElementById("guest-phone").value = "+49123456789";'
        );
        $this->clickButton($client, 'booking-submit-btn');

        $client->waitForElementToContain('#booking-confirmation', 'Vielen Dank');
        $confirmation = $client->getCrawler()->filter('#conf-details')->text();
        $this->assertStringContainsString('Anna Bergmann', $confirmation);
        $this->assertStringContainsString('605', $confirmation);

        // Die Buchung muss tatsächlich in der Datenbank gelandet sein
        self::ensureKernelShutdown();
        $em = self::bootKernel()->getContainer()->get('doctrine')->getManager();
        $bookings = $em->getRepository(Booking::class)->findAll();

        $this->assertCount(1, $bookings);
        $this->assertSame('anna@example.com', $bookings[0]->getGuestEmail());
        $this->assertSame(605.0, (float) $bookings[0]->getTotalPrice());
    }

    public function testBookedPeriodIsRejectedInBrowser(): void
    {
        self::ensureKernelShutdown();
        $em = self::bootKernel()->getContainer()->get('doctrine')->getManager();
        $room = $em->getRepository(Room::class)->findOneBy(['slug' => 'wohnung-hafenblick']);

        $booking = new Booking();
        $booking->setRoom($room);
        $booking->setStartDate(new \DateTime(self::CHECK_IN));
        $booking->setEndDate(new \DateTime(self::CHECK_OUT));
        $booking->setGuestName('Bestandsgast');
        $booking->setGuestEmail('bestand@example.com');
        $booking->setTotalPrice('605.00');
        $booking->setSource('website');
        $booking->setStatus('confirmed');
        $booking->setBookingHash(bin2hex(random_bytes(32)));
        $em->persist($booking);
        $em->flush();

        $client = self::createPantherClient();
        $client->request('GET', '/');
        $client->waitForVisibility('#rooms-container article');

        $this->fillStayDates($client);
        $this->clickButton($client, 'check-submit-btn');

        $client->waitForElementToContain('#availability-result', 'leider belegt');
        $this->assertStringContainsString(
            'hidden',
            (string) $client->getCrawler()->filter('#booking-form')->attr('class'),
            'Bei Belegungskonflikt darf das Buchungsformular nicht erscheinen'
        );
    }

    private function fillStayDates(Client $client): void
    {
        $client->getWebDriver()->executeScript(
            sprintf(
                'document.getElementById("booking-checkin").value = "%s";'
                .'document.getElementById("booking-checkout").value = "%s";',
                self::CHECK_IN,
                self::CHECK_OUT
            )
        );
    }

    /**
     * JS-Klick statt Maus-Klick: Der fixierte Header würde den Button in der
     * Headless-Ansicht überdecken. Der Click-Event und damit der komplette
     * Buchungsflow werden trotzdem real ausgelöst.
     */
    private function clickButton(Client $client, string $id): void
    {
        $client->getWebDriver()->executeScript(
            sprintf('document.getElementById("%s").click();', $id)
        );
    }

    private function bootEntityManagerWithFreshSchema(): EntityManagerInterface
    {
        self::ensureKernelShutdown();
        $em = self::bootKernel()->getContainer()->get('doctrine')->getManager();

        $schemaTool = new SchemaTool($em);
        $metadatas = $em->getMetadataFactory()->getAllMetadata();
        $schemaTool->dropSchema($metadatas);
        $schemaTool->createSchema($metadatas);

        return $em;
    }
}
