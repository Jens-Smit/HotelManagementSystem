<?php
declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Service\IcalUrlValidator;
use PHPUnit\Framework\TestCase;

class IcalUrlValidatorTest extends TestCase
{
    private IcalUrlValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new IcalUrlValidator();
    }

    public function testEmptyUrlIsValid(): void
    {
        $this->assertNull($this->validator->validate(null));
        $this->assertNull($this->validator->validate(''));
    }

    public function testPublicHttpsUrlIsValid(): void
    {
        $this->assertNull($this->validator->validate('https://admin.booking.com/ical/feed.ics'));
    }

    public function testHttpUrlIsRejected(): void
    {
        $error = $this->validator->validate('http://admin.booking.com/ical/feed.ics');
        $this->assertNotNull($error);
        $this->assertStringContainsString('HTTPS', $error);
    }

    public function testLocalhostIsRejected(): void
    {
        $this->assertNotNull($this->validator->validate('https://localhost/feed.ics'));
    }

    public function testPrivateRangesAreRejected(): void
    {
        $this->assertNotNull($this->validator->validate('https://127.0.0.1/feed.ics'));
        $this->assertNotNull($this->validator->validate('https://10.0.0.5/feed.ics'));
        $this->assertNotNull($this->validator->validate('https://192.168.1.10/feed.ics'));
        $this->assertNotNull($this->validator->validate('https://172.16.0.1/feed.ics'));
    }

    public function testUnresolvableHostIsRejected(): void
    {
        $this->assertNotNull($this->validator->validate('https://nicht-loesbar.invalid/feed.ics'));
    }

    public function testMalformedUrlIsRejected(): void
    {
        $this->assertNotNull($this->validator->validate('nicht-eine-url'));
        $this->assertNotNull($this->validator->validate('https://'));
    }
}
