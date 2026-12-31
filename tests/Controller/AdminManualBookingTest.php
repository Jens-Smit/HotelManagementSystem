<?php
declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Component\HttpFoundation\Response;

class AdminManualBookingTest extends AdminApiTestCase
{
    public function testAdminCanCreateManualBookingWithGuestCount(): void
    {
        $room = $this->createRoom();
        $this->loginAdmin();

        $this->requestJson('POST', '/api/admin/bookings', [
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2031-05-01',
            'end_date' => '2031-05-04',
            'guest_name' => 'Erika Muster',
            'guest_email' => 'erika@example.com',
            'guest_count' => 3,
            'notes' => 'Telefonisch gebucht',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $data = $this->responseData();
        $this->assertTrue($data['success']);
        $this->assertSame('manual', $data['data']['source']);
        $this->assertSame('confirmed', $data['data']['status']);
        $this->assertSame(3, $data['data']['guest_count']);
        // 3 Nächte à 100 € + 50 € Endreinigung
        $this->assertSame('350.00', $data['data']['total_price']);
    }

    public function testGuestCountAboveCapacityIsRejected(): void
    {
        $room = $this->createRoom(); // Kapazität 4
        $this->loginAdmin();

        $this->requestJson('POST', '/api/admin/bookings', [
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2031-05-01',
            'end_date' => '2031-05-04',
            'guest_name' => 'Zu viele',
            'guest_email' => 'viele@example.com',
            'guest_count' => 5,
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertSame('INVALID_GUEST_COUNT', $this->responseData()['error']);
    }

    public function testOverlappingManualBookingIsRejected(): void
    {
        $room = $this->createRoom();
        $this->createBooking($room, '2031-05-01', '2031-05-05');
        $this->loginAdmin();

        $this->requestJson('POST', '/api/admin/bookings', [
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2031-05-04',
            'end_date' => '2031-05-08',
            'guest_name' => 'Konflikt',
            'guest_email' => 'konflikt@example.com',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        $this->assertSame('INTERNAL_CONFLICT', $this->responseData()['error']);
    }

    public function testAdminCanBlockPeriodForMaintenance(): void
    {
        $room = $this->createRoom();
        $this->loginAdmin();

        $this->requestJson('POST', '/api/admin/bookings', [
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2031-05-01',
            'end_date' => '2031-05-05',
            'status' => 'blocked',
            'notes' => 'Wartung',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $data = $this->responseData();
        $this->assertSame('blocked', $data['data']['status']);
        $this->assertSame('0.00', $data['data']['total_price']);
        $this->assertSame('manual', $data['data']['source']);
    }

    public function testAdminCanPatchGuestFieldsAndDates(): void
    {
        $room = $this->createRoom();
        $booking = $this->createBooking($room, '2031-05-01', '2031-05-05', 'confirmed', 2);
        $this->loginAdmin();

        $this->requestJson('PATCH', '/api/admin/bookings/' . $booking->getId()->toRfc4122(), [
            'guest_name' => 'Neuer Name',
            'guest_count' => 4,
            'notes' => 'Geändert',
            'start_date' => '2031-05-02',
            'end_date' => '2031-05-06',
        ]);
        $this->assertResponseIsSuccessful();

        $data = $this->responseData()['data'];
        $this->assertSame('Neuer Name', $data['guest_name']);
        $this->assertSame(4, $data['guest_count']);
        $this->assertSame('Geändert', $data['notes']);
        $this->assertSame('2031-05-02', $data['start_date']);
        // 4 Nächte à 100 € + 50 € Reinigung
        $this->assertSame('450.00', $data['total_price']);
    }

    public function testDateChangeToOccupiedRangeIsRejected(): void
    {
        $room = $this->createRoom();
        $booking = $this->createBooking($room, '2031-05-01', '2031-05-05');
        $this->createBooking($room, '2031-05-10', '2031-05-15');
        $this->loginAdmin();

        $this->requestJson('PATCH', '/api/admin/bookings/' . $booking->getId()->toRfc4122(), [
            'start_date' => '2031-05-12',
            'end_date' => '2031-05-18',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
    }

    public function testPublicBookingApiAcceptsGuestCount(): void
    {
        $room = $this->createRoom();

        $this->requestJson('POST', '/api/bookings', [
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2031-05-01',
            'end_date' => '2031-05-04',
            'guest_name' => 'Webgast',
            'guest_email' => 'web@example.com',
            'guest_count' => 2,
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        // Abwärtskompatibel: ohne guest_count weiterhin möglich
        $this->requestJson('POST', '/api/bookings', [
            'room_id' => $room->getId()->toRfc4122(),
            'start_date' => '2031-06-01',
            'end_date' => '2031-06-04',
            'guest_name' => 'Webgast 2',
            'guest_email' => 'web2@example.com',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }
}
