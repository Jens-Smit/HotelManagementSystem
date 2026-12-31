<?php
declare(strict_types=1);

namespace App\Tests\Integration\Controller;

use App\Controller\Api\BookingController;
use App\Repository\BookingRepository;
use App\Service\BookingService;
use App\Service\PaymentService;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class BookingRateLimitTest extends KernelTestCase
{
    private BookingController $controller;

    protected function setUp(): void
    {
        self::bootKernel();

        /** @var ValidatorInterface $validator */
        $validator = static::getContainer()->get(ValidatorInterface::class);

        $this->controller = new BookingController(
            $this->createMock(BookingService::class),
            $this->createMock(BookingRepository::class),
            $this->createMock(PaymentService::class),
            $validator,
            $this->createMock(SerializerInterface::class),
            $this->createLimiterFactory(),
        );
    }

    public function testRequestsBelowLimitAreProcessed(): void
    {
        $response = $this->createBooking();

        $this->assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode());
        $data = json_decode((string) $response->getContent(), true);
        $this->assertIsArray($data);
        $this->assertFalse($data['success']);
        $this->assertSame('VALIDATION_ERROR', $data['error']);
    }

    public function testExceedingLimitReturns429(): void
    {
        $first = $this->createBooking();
        $this->assertSame(Response::HTTP_BAD_REQUEST, $first->getStatusCode());

        $second = $this->createBooking();
        $this->assertSame(Response::HTTP_BAD_REQUEST, $second->getStatusCode());

        $third = $this->createBooking();
        $this->assertSame(Response::HTTP_TOO_MANY_REQUESTS, $third->getStatusCode());

        $data = json_decode((string) $third->getContent(), true);
        $this->assertIsArray($data);
        $this->assertFalse($data['success']);
        $this->assertSame('RATE_LIMIT_EXCEEDED', $data['error']);
        $this->assertArrayHasKey('message', $data);
        $this->assertArrayHasKey('retry_after', $data);
        $this->assertGreaterThan(0, $data['retry_after']);
    }

    private function createLimiterFactory(): RateLimiterFactory
    {
        return new RateLimiterFactory(
            [
                'id' => 'booking_create_limiter',
                'policy' => 'sliding_window',
                'limit' => 2,
                'interval' => '10 minutes',
            ],
            new CacheStorage(new ArrayAdapter()),
        );
    }

    private function createBooking(): JsonResponse
    {
        $request = Request::create('/api/bookings', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}');

        return $this->controller->create($request);
    }
}
