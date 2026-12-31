<?php
declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Repository\BookingRepository;
use App\Service\ICalSyncService;
use App\Service\SettingsService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\Cache\CacheInterface;

/**
 * iCal-Feed-Caching (ICAL_CACHE_TTL): Innerhalb der TTL darf kein zweiter
 * HTTP-Abruf erfolgen; mit TTL 0 wird jeder Abruf ausgeführt.
 */
class ICalCacheTest extends TestCase
{
    public function testSecondFetchWithinTtlDoesNotHitHttp(): void
    {
        $calls = 0;
        $client = new MockHttpClient(function () use (&$calls): MockResponse {
            $calls++;

            return new MockResponse("BEGIN:VCALENDAR\nVERSION:2.0\nEND:VCALENDAR");
        });

        $settings = $this->createMock(SettingsService::class);
        $settings->method('getIcalCacheTtl')->willReturn(300);
        $settings->method('getIcalFetchTimeout')->willReturn(5);

        $service = new ICalSyncService(
            $this->createMock(BookingRepository::class),
            $this->createMock(EntityManagerInterface::class),
            new NullLogger(),
            $settings,
            $client,
            new ArrayAdapter(),
        );

        $service->fetchAndParseICal('https://example.com/feed.ics');
        $service->fetchAndParseICal('https://example.com/feed.ics');
        $service->fetchAndParseICal('https://example.com/feed.ics');

        $this->assertSame(1, $calls, 'Innerhalb der TTL darf der Feed nur einmal abgerufen werden');
    }

    public function testDifferentUrlsAreCachedSeparately(): void
    {
        $calls = [];
        $client = new MockHttpClient(function (string $method, string $url) use (&$calls): MockResponse {
            $calls[] = $url;

            return new MockResponse("BEGIN:VCALENDAR\nVERSION:2.0\nEND:VCALENDAR");
        });

        $settings = $this->createMock(SettingsService::class);
        $settings->method('getIcalCacheTtl')->willReturn(300);
        $settings->method('getIcalFetchTimeout')->willReturn(5);

        $service = new ICalSyncService(
            $this->createMock(BookingRepository::class),
            $this->createMock(EntityManagerInterface::class),
            new NullLogger(),
            $settings,
            $client,
            new ArrayAdapter(),
        );

        $service->fetchAndParseICal('https://booking.example.com/feed.ics');
        $service->fetchAndParseICal('https://homeaway.example.com/feed.ics');

        $this->assertCount(2, $calls);
        $this->assertSame([
            'https://booking.example.com/feed.ics',
            'https://homeaway.example.com/feed.ics',
        ], $calls);
    }

    public function testTtlZeroDisablesCache(): void
    {
        $calls = 0;
        $client = new MockHttpClient(function () use (&$calls): MockResponse {
            $calls++;

            return new MockResponse("BEGIN:VCALENDAR\nVERSION:2.0\nEND:VCALENDAR");
        });

        $settings = $this->createMock(SettingsService::class);
        $settings->method('getIcalCacheTtl')->willReturn(0);
        $settings->method('getIcalFetchTimeout')->willReturn(5);

        $service = new ICalSyncService(
            $this->createMock(BookingRepository::class),
            $this->createMock(EntityManagerInterface::class),
            new NullLogger(),
            $settings,
            $client,
            new ArrayAdapter(),
        );

        $service->fetchAndParseICal('https://example.com/feed.ics');
        $service->fetchAndParseICal('https://example.com/feed.ics');

        $this->assertSame(2, $calls, 'Ohne Caching (TTL 0) muss jeder Abruf ausgeführt werden');
    }

    public function testFailedFetchIsNotCached(): void
    {
        $success = false;
        $client = new MockHttpClient(function () use (&$success): MockResponse {
            if (!$success) {
                $success = true;

                return new MockResponse('', ['http_code' => 500]);
            }

            return new MockResponse("BEGIN:VCALENDAR\nVERSION:2.0\nEND:VCALENDAR");
        });

        $settings = $this->createMock(SettingsService::class);
        $settings->method('getIcalCacheTtl')->willReturn(300);
        $settings->method('getIcalFetchTimeout')->willReturn(5);

        /** @var CacheInterface&ArrayAdapter $cache */
        $cache = new ArrayAdapter();

        $service = new ICalSyncService(
            $this->createMock(BookingRepository::class),
            $this->createMock(EntityManagerInterface::class),
            new NullLogger(),
            $settings,
            $client,
            $cache,
        );

        try {
            $service->fetchAndParseICal('https://flaky.example.com/feed.ics');
            $this->fail('Der erste Abruf muss mit einer Exception fehlschlagen');
        } catch (\Exception) {
            // erwarteter HTTP-Fehler
        }

        $events = $service->fetchAndParseICal('https://flaky.example.com/feed.ics');

        $this->assertSame([], $events, 'Nach dem Fehler muss der Feed frisch abgerufen werden');
    }
}
