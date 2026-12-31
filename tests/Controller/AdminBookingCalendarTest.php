<?php
declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Component\HttpFoundation\Response;

class AdminBookingCalendarTest extends AdminApiTestCase
{
    public function testCalendarReturnsBookingsPerRoom(): void
    {
        $roomA = $this->createRoom('Wohnung A', 'wohnung-a');
        $roomB = $this->createRoom('Wohnung B', 'wohnung-b');
        $this->createBooking($roomA, '2031-06-01', '2031-06-05', 'confirmed', 3);
        $this->loginAdmin();

        $this->client->request('GET', '/api/admin/bookings/calendar?from=2031-06-01&to=2031-06-30');
        $this->assertResponseIsSuccessful();

        $data = $this->responseData();
        $this->assertSame('2031-06-01', $data['from']);
        $this->assertSame('2031-06-30', $data['to']);
        $this->assertCount(2, $data['data']);

        $byName = [];
        foreach ($data['data'] as $row) {
            $byName[$row['room']['name']] = $row;
        }
        $this->assertCount(1, $byName['Wohnung A']['bookings']);
        $this->assertCount(0, $byName['Wohnung B']['bookings']);

        $booking = $byName['Wohnung A']['bookings'][0];
        $this->assertSame('Testgast', $booking['guest_name']);
        $this->assertSame(3, $booking['guest_count']);
        $this->assertSame('2031-06-01', $booking['start_date']);
        $this->assertSame('2031-06-05', $booking['end_date']);
        $this->assertSame('website', $booking['source']);
        $this->assertSame('confirmed', $booking['status']);
    }

    public function testCalendarIncludesAdjacentButNotOutsideBookings(): void
    {
        $room = $this->createRoom();
        // Grenzt: endet genau am Range-Start
        $this->createBooking($room, '2031-05-28', '2031-06-01');
        // Überlappt: ragt in den Range
        $this->createBooking($room, '2031-06-10', '2031-07-05');
        // Außerhalb: liegt komplett nach dem Range
        $this->createBooking($room, '2031-07-10', '2031-07-15');
        // Storniert: wird nicht angezeigt
        $this->createBooking($room, '2031-06-15', '2031-06-18', 'cancelled');
        $this->loginAdmin();

        $this->client->request('GET', '/api/admin/bookings/calendar?from=2031-06-01&to=2031-06-30');
        $this->assertResponseIsSuccessful();

        $bookings = $this->responseData()["data"][0]["bookings"];
        $bookings = $this->responseData()['data'][0]['bookings'];
        $this->assertCount(2, $bookings);

        $starts = array_column($bookings, 'start_date');
        sort($starts);
        $this->assertSame(['2031-05-28', '2031-06-10'], $starts);

        // Buchung behält ihre echten Daten, auch wenn sie über den Range hinausragt
        $overlapping = array_values(array_filter($bookings, fn (array $b) => $b['start_date'] === '2031-06-10'))[0];
        $this->assertSame('2031-07-05', $overlapping['end_date']);
    }

    public function testCalendarHidesInactiveRoomsByDefault(): void
    {
        $this->createRoom('Aktiv', 'aktiv', true);
        $this->createRoom('Inaktiv', 'inaktiv', false);
        $this->loginAdmin();

        $this->client->request('GET', '/api/admin/bookings/calendar?from=2031-06-01&to=2031-06-30');
        $this->assertCount(1, $this->responseData()['data']);
        $this->assertSame('Aktiv', $this->responseData()['data'][0]['room']['name']);

        $this->client->request('GET', '/api/admin/bookings/calendar?from=2031-06-01&to=2031-06-30&includeInactive=1');
        $this->assertCount(2, $this->responseData()['data']);
    }

    public function testCalendarRequiresValidRange(): void
    {
        $this->loginAdmin();

        $this->client->request('GET', '/api/admin/bookings/calendar');
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);

        $this->client->request('GET', '/api/admin/bookings/calendar?from=2031-06-30&to=2031-06-01');
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testCalendarRequiresAdminRole(): void
    {
        $this->client->request('GET', '/api/admin/bookings/calendar?from=2031-06-01&to=2031-06-30');
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }
}
