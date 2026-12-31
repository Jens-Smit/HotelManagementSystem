<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\Booking;
use App\Repository\BookingRepository;
use App\Repository\GuestAccessTokenRepository;
use App\Service\MagicLinkService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class MagicLinkServiceTest extends TestCase
{
    private BookingRepository&MockObject $bookingRepository;
    private GuestAccessTokenRepository&MockObject $tokenRepository;
    private MailerInterface&MockObject $mailer;

    protected function setUp(): void
    {
        $this->bookingRepository = $this->createMock(BookingRepository::class);
        $this->tokenRepository = $this->createMock(GuestAccessTokenRepository::class);
        $this->mailer = $this->createMock(MailerInterface::class);
    }

    private function service(): MagicLinkService
    {
        return new MagicLinkService(
            $this->bookingRepository,
            $this->tokenRepository,
            $this->mailer,
            $this->createMock(LoggerInterface::class),
            'http://localhost:3000',
            'noreply@example.de',
            'Ferienwohnung Test'
        );
    }

    public function testNoMailAndNoTokenWithoutActiveTrip(): void
    {
        $this->bookingRepository->method('findActiveByGuestEmail')->willReturn([]);
        $this->tokenRepository->expects($this->never())->method('save');
        $this->mailer->expects($this->never())->method('send');

        $this->assertNull($this->service()->requestForEmail('gast@example.com'));
    }

    public function testInvalidEmailReturnsNull(): void
    {
        $this->bookingRepository->expects($this->never())->method('findActiveByGuestEmail');
        $this->mailer->expects($this->never())->method('send');

        $this->assertNull($this->service()->requestForEmail('not-an-email'));
    }

    public function testTokenCreatedAndMailSentWithActiveTrip(): void
    {
        $booking = $this->createMock(Booking::class);
        $this->bookingRepository->method('findActiveByGuestEmail')->willReturn([$booking]);

        $this->tokenRepository->expects($this->once())->method('save');
        $this->mailer->expects($this->once())->method('send')
            ->with(self::callback(static function (Email $email): bool {
                $html = $email->getHtmlBody();
                if (!is_string($html)) {
                    $html = $html->toString();
                }

                return str_contains($html, '/guest/reservation?token=') && str_contains($html, '15 Minuten');
            }));

        $token = $this->service()->requestForEmail('gast@example.com');

        $this->assertNotNull($token);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
    }

    public function testSenderComesFromConfiguration(): void
    {
        $booking = $this->createMock(Booking::class);
        $this->bookingRepository->method('findActiveByGuestEmail')->willReturn([$booking]);

        $captured = null;
        $this->mailer->method('send')->willReturnCallback(function (Email $email) use (&$captured): void {
            $captured = $email;
        });

        $this->service()->requestForEmail('gast@example.com');

        $this->assertInstanceOf(Email::class, $captured);
        $this->assertEquals(
            [new \Symfony\Component\Mime\Address('noreply@example.de', 'Ferienwohnung Test')],
            $captured->getFrom()
        );
        $this->assertStringNotContainsString('jenssmit.de', $captured->getFrom()[0]->toString());
    }
}
