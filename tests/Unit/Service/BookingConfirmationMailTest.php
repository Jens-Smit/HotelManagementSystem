<?php
declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Booking;
use App\Entity\Room;
use App\Service\PaymentMailService;
use App\Service\SettingsService;
use App\Service\TemplateService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Buchungsbestätigungs-E-Mail: Versand über die Vorlage, Empfänger ist die
 * Gast-E-Mail, Absender kommt aus der Konfiguration (CONTACT_FROM_EMAIL /
 * CONTACT_FROM_NAME).
 */
class BookingConfirmationMailTest extends TestCase
{
    public function testSendBookingConfirmationUsesTemplateAndConfiguredSender(): void
    {
        $booking = $this->createBooking();

        $templateService = $this->createMock(TemplateService::class);
        $templateService->method('render')
            ->with(TemplateService::KEY_BOOKING_CONFIRMATION, self::callback(
                fn (array $values) => ($values['booking_reference'] ?? '') === $booking->getBookingHash()
            ))
            ->willReturn([
                'subject' => 'Ihre Buchungsbestätigung',
                'body' => '<p>Bestätigung</p>',
            ]);

        $settingsService = $this->createMock(SettingsService::class);
        $settingsService->method('getDepositPercent')->willReturn(30);

        $captured = null;
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->method('send')->willReturnCallback(function (Email $message) use (&$captured): void {
            $captured = $message;
        });

        $service = new PaymentMailService(
            $mailer,
            $templateService,
            $settingsService,
            new NullLogger(),
            'noreply@example.de',
            'Altstadtferienwohnung',
        );

        $this->assertTrue($service->sendBookingConfirmation($booking));
        $this->assertInstanceOf(Email::class, $captured);
        $this->assertSame('Ihre Buchungsbestätigung', $captured->getSubject());
        $this->assertEquals([new Address('gast@example.com')], $captured->getTo());
        $this->assertEquals([new Address('noreply@example.de', 'Altstadtferienwohnung')], $captured->getFrom());
    }

    public function testConfirmationTemplateExistsInDefaults(): void
    {
        $templateService = new TemplateService(
            $this->createMock(\App\Repository\MessageTemplateRepository::class),
            new NullLogger(),
        );

        $this->assertTrue($templateService->isKnownKey(TemplateService::KEY_BOOKING_CONFIRMATION));

        $defaults = $templateService->defaults();
        $this->assertArrayHasKey(TemplateService::KEY_BOOKING_CONFIRMATION, $defaults);
        $this->assertSame('email', $defaults[TemplateService::KEY_BOOKING_CONFIRMATION]['type']);
        $this->assertNotNull($defaults[TemplateService::KEY_BOOKING_CONFIRMATION]['subject']);
    }

    private function createBooking(): Booking
    {
        $room = new Room();
        $room->setName('Altstadtwohnung');
        $room->setSlug('altstadt-' . uniqid());
        $room->setCapacity(2);
        $room->setBasePrice('100.00');
        $room->setIsActive(true);

        $booking = new Booking();
        $booking->setRoom($room);
        $booking->setStartDate(new \DateTime('2030-06-05'));
        $booking->setEndDate(new \DateTime('2030-06-10'));
        $booking->setGuestName('Max Mustermann');
        $booking->setGuestEmail('gast@example.com');
        $booking->setTotalPrice('500.00');
        $booking->setSource('website');
        $booking->setStatus('confirmed');
        $booking->setBookingHash(bin2hex(random_bytes(16)));

        return $booking;
    }
}
