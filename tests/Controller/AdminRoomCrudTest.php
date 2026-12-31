<?php
declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Component\HttpFoundation\Response;

class AdminRoomCrudTest extends AdminApiTestCase
{
    public function testAdminCanCreateRoom(): void
    {
        $this->loginAdmin();

        $this->requestJson('POST', '/api/admin/rooms', [
            'name' => 'Wohnung Seeblick',
            'capacity' => 3,
            'basePrice' => '120.00',
            'cleaningFee' => '60.00',
            'description' => 'Schöne Wohnung',
            'amenities' => ['WLAN', 'Balkon'],
            'features' => ['Küche'],
            'sizeSqm' => 55,
            'floor' => 'Erdgeschoss',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $data = $this->responseData();
        $this->assertTrue($data['success']);
        $this->assertSame('Wohnung Seeblick', $data['data']['name']);
        $this->assertSame('wohnung-seeblick', $data['data']['slug']);
        $this->assertSame(['WLAN', 'Balkon'], $data['data']['amenities']);
        $this->assertSame(55, $data['data']['sizeSqm']);
        $this->assertTrue($data['data']['isActive']);
    }

    public function testCreateRoomValidatesRequiredFields(): void
    {
        $this->loginAdmin();

        $this->requestJson('POST', '/api/admin/rooms', ['name' => '', 'capacity' => 0, 'basePrice' => 'abc']);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $data = $this->responseData();
        $this->assertSame('VALIDATION_ERROR', $data['error']);
        $this->assertNotEmpty($data['errors']);
    }

    public function testCreateRoomRejectsSlugCollision(): void
    {
        $this->createRoom('Wohnung Duplikat', 'wohnung-duplikat');
        $this->loginAdmin();

        $this->requestJson('POST', '/api/admin/rooms', ['name' => 'Wohnung Duplikat', 'capacity' => 2, 'basePrice' => '80.00']);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertSame('SLUG_COLLISION', $this->responseData()['error']);
    }

    public function testPatchAcceptsExtendedRoomFields(): void
    {
        $room = $this->createRoom();
        $this->loginAdmin();

        $this->requestJson('PATCH', '/api/admin/rooms/' . $room->getId()->toRfc4122(), [
            'description' => 'Neue Beschreibung',
            'amenities' => ['Meerblick'],
            'features' => ['Spülmaschine'],
            'sizeSqm' => 70,
            'floor' => '2. OG',
        ]);
        $this->assertResponseIsSuccessful();

        $data = $this->responseData();
        $this->assertTrue($data['success']);
        $this->assertSame('Neue Beschreibung', $data['data']['description']);
        $this->assertSame(['Meerblick'], $data['data']['amenities']);
        $this->assertSame(70, $data['data']['sizeSqm']);
        $this->assertSame('2. OG', $data['data']['floor']);
    }

    public function testPatchRejectsInvalidSizeSqm(): void
    {
        $room = $this->createRoom();
        $this->loginAdmin();

        $this->requestJson('PATCH', '/api/admin/rooms/' . $room->getId()->toRfc4122(), ['sizeSqm' => 0]);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testPatchAllowsClearingCleaningFee(): void
    {
        $room = $this->createRoom();
        $this->loginAdmin();
        $uri = '/api/admin/rooms/' . $room->getId()->toRfc4122();

        $this->requestJson('PATCH', $uri, ['cleaningFee' => '']);
        $this->assertResponseIsSuccessful();
        $this->assertNull($this->responseData()['data']['cleaningFee']);

        $this->requestJson('PATCH', $uri, ['cleaningFee' => null]);
        $this->assertResponseIsSuccessful();
        $this->assertNull($this->responseData()['data']['cleaningFee']);
    }

    public function testPatchRejectsNonHttpsIcalUrl(): void
    {
        $room = $this->createRoom();
        $this->loginAdmin();

        $this->requestJson('PATCH', '/api/admin/rooms/' . $room->getId()->toRfc4122(), ['icalUrlGoogle' => 'http://example.com/feed.ics']);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertStringContainsString('HTTPS', $this->responseData()['message']);
    }

    public function testPatchRejectsInternalIcalUrl(): void
    {
        $room = $this->createRoom();
        $this->loginAdmin();

        $this->requestJson('PATCH', '/api/admin/rooms/' . $room->getId()->toRfc4122(), ['icalUrlBooking' => 'https://localhost/feed.ics']);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertStringContainsString('Interne Adressen', $this->responseData()['message']);
    }

    public function testPatchAcceptsBookingComExtranetUrl(): void
    {
        $room = $this->createRoom();
        $this->loginAdmin();
        $uri = '/api/admin/rooms/' . $room->getId()->toRfc4122();

        $this->requestJson('PATCH', $uri, ['bookingComExtranetUrl' => 'https://admin.booking.com/hotel/hoteladmin.html?hotel_id=1234567']);
        $this->assertResponseIsSuccessful();
        $data = $this->responseData();
        $this->assertTrue($data['success']);
        $this->assertSame('https://admin.booking.com/hotel/hoteladmin.html?hotel_id=1234567', $data['data']['channels']['booking_com']['extranet_url']);

        $this->requestJson('PATCH', $uri, ['bookingComExtranetUrl' => null]);
        $this->assertResponseIsSuccessful();
        $this->assertNull($this->responseData()['data']['channels']['booking_com']['extranet_url']);
    }

    public function testPatchRejectsNonHttpsExtranetUrl(): void
    {
        $room = $this->createRoom();
        $this->loginAdmin();

        $this->requestJson('PATCH', '/api/admin/rooms/' . $room->getId()->toRfc4122(), ['bookingComExtranetUrl' => 'http://admin.booking.com/hotel/hoteladmin.html']);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertStringContainsString('HTTPS', $this->responseData()['message']);
    }

    public function testPatchRejectsInternalExtranetUrl(): void
    {
        $room = $this->createRoom();
        $this->loginAdmin();

        $this->requestJson('PATCH', '/api/admin/rooms/' . $room->getId()->toRfc4122(), ['bookingComExtranetUrl' => 'https://127.0.0.1/extranet']);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertStringContainsString('Interne Adressen', $this->responseData()['message']);
    }

    public function testDeactivatedRoomIsStillVisibleInAdmin(): void
    {
        $room = $this->createRoom('Alte Wohnung', 'alte-wohnung', false);
        $this->loginAdmin();

        $this->client->request('GET', '/api/admin/rooms');
        $this->assertResponseIsSuccessful();
        $data = $this->responseData();
        $found = array_values(array_filter($data['data'], fn (array $r) => $r['id'] === $room->getId()->toRfc4122()));
        $this->assertCount(1, $found);
        $this->assertFalse($found[0]['isActive']);
    }

    public function testNonAdminCannotCreateRooms(): void
    {
        $user = $this->createUser('user@example.com', 'password123', []);
        $this->authenticateWithToken($user);

        $this->requestJson('POST', '/api/admin/rooms', ['name' => 'X', 'capacity' => 2, 'basePrice' => '50.00']);
        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }
}
