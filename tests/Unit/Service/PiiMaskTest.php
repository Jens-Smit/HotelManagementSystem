<?php
declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Support\PiiMask;
use PHPUnit\Framework\TestCase;

/**
 * Pseudonymisierung personenbezogener Daten für Log-Kontexte.
 */
class PiiMaskTest extends TestCase
{
    public function testEmailIsMasked(): void
    {
        $masked = PiiMask::email('max.mustermann@example.com');

        $this->assertStringNotContainsString('max.mustermann', $masked, 'Der lokale Teil muss maskiert sein');
        $this->assertStringStartsWith('m***@', $masked);
    }

    public function testEmailMaskIsDeterministic(): void
    {
        $this->assertSame(PiiMask::email('a@b.de'), PiiMask::email('a@b.de'));
        $this->assertNotSame(PiiMask::email('a@b.de'), PiiMask::email('c@b.de'));
    }

    public function testEmptyEmailStaysEmpty(): void
    {
        $this->assertSame('', PiiMask::email(''));
        $this->assertSame('', PiiMask::email(null));
        $this->assertSame('***', PiiMask::email('invalid'));
    }

    public function testNameAndPhoneAreMasked(): void
    {
        $this->assertSame('', PiiMask::name(''));
        $this->assertStringNotContainsString('ustermann', PiiMask::name('Max Mustermann'));
        $this->assertStringNotContainsString('123456', PiiMask::phone('+49 123 456789'));
    }
}
