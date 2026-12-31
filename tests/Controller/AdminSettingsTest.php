<?php
declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Component\HttpFoundation\Response;

class AdminSettingsTest extends AdminApiTestCase
{
    public function testSettingsListContainsWhitelistedKeysWithDefaults(): void
    {
        $this->loginAdmin();

        $this->client->request('GET', '/api/admin/settings');
        $this->assertResponseIsSuccessful();

        $keys = array_column($this->responseData()['data'], 'key');
        $this->assertSame([
            'ICAL_FETCH_TIMEOUT',
            'BOOKING_FAIL_STRATEGY',
            'ICAL_CACHE_TTL',
            'MAX_FILE_SIZE',
            'PAYMENT_DEPOSIT_ENABLED',
            'PAYMENT_DEPOSIT_PERCENT',
            'PAYMENT_DEADLINE_DAYS',
            'PAYMENT_GRACE_DAYS',
            'PAYMENT_EXCLUDE_MANUAL',
            'PAYMENT_BANK_DETAILS',
            'CANCELLATION_POLICY',
        ], $keys);

        $failStrategy = $this->responseData()['data'][1];
        $this->assertSame('closed', $failStrategy['value']);
        $this->assertStringContainsString('closed', $failStrategy['description']);
    }

    public function testSettingsUpdatePersistsAndOverridesEnv(): void
    {
        $this->loginAdmin();

        $this->requestJson('PUT', '/api/admin/settings', ['BOOKING_FAIL_STRATEGY' => 'open']);
        $this->assertResponseIsSuccessful();
        $data = $this->responseData();
        $this->assertTrue($data['success']);

        $strategy = array_values(array_filter($data['data'], fn (array $s) => $s['key'] === 'BOOKING_FAIL_STRATEGY'))[0];
        $this->assertSame('open', $strategy['value']);
        $this->assertSame('closed', $strategy['default'], 'Env-/Code-Default bleibt sichtbar');
    }

    public function testUnknownKeyIsRejected(): void
    {
        $this->loginAdmin();

        $this->requestJson('PUT', '/api/admin/settings', ['MAILER_DSN' => 'smtp://evil']);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertSame('VALIDATION_ERROR', $this->responseData()['error']);
    }

    public function testInvalidValueIsRejected(): void
    {
        $this->loginAdmin();

        $this->requestJson('PUT', '/api/admin/settings', ['BOOKING_FAIL_STRATEGY' => 'maybe']);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->requestJson('PUT', '/api/admin/settings', ['ICAL_FETCH_TIMEOUT' => 0]);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testSettingsRequireAdminRole(): void
    {
        $this->client->request('GET', '/api/admin/settings');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }
}
