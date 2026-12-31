<?php
declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Repository\SettingRepository;
use App\Service\AuditLoggerService;
use App\Service\SettingsService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Festlegung: Bei nicht erreichbarem Portal (iCal-Prüffehler während der
 * Buchung) wird abgelehnt. Der Default der Fail-Strategie muss "closed"
 * sein – Web-Buchungen dürfen ohne erfolgreiche Live-Prüfung nicht durchgehen.
 */
class SettingsServiceDefaultsTest extends TestCase
{
    public function testBookingFailStrategyDefaultsToClosed(): void
    {
        /** @var SettingRepository&MockObject $settingRepository */
        $settingRepository = $this->createMock(SettingRepository::class);
        $settingRepository->method('findOneBy')->willReturn(null);

        /** @var EntityManagerInterface&MockObject $entityManager */
        $entityManager = $this->createMock(EntityManagerInterface::class);

        /** @var AuditLoggerService&MockObject $auditLogger */
        $auditLogger = $this->createMock(AuditLoggerService::class);

        $service = new SettingsService($settingRepository, $entityManager, $auditLogger);

        $this->assertSame('closed', $service->getBookingFailStrategy());
    }
}
