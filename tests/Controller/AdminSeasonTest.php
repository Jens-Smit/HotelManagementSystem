<?php
declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Component\HttpFoundation\Response;

class AdminSeasonTest extends AdminApiTestCase
{
    public function testAdminCanCreateListUpdateAndDeleteSeasons(): void
    {
        $room = $this->createRoom();
        $roomId = $room->getId()->toRfc4122();
        $this->loginAdmin();

        $this->requestJson('POST', "/api/admin/rooms/{$roomId}/seasons", [
            'name' => 'Hauptsaison',
            'startDate' => '2031-07-01',
            'endDate' => '2031-08-31',
            'pricePerNight' => '155.00',
            'cleaningFee' => '75.00',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $season = $this->responseData();
        $this->assertTrue($season['success']);
        $seasonId = $season['data']['id'];

        $this->client->request('GET', "/api/admin/rooms/{$roomId}/seasons");
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $this->responseData()['data']);

        $this->requestJson('PATCH', "/api/admin/seasons/{$seasonId}", ['pricePerNight' => '160.00']);
        $this->assertResponseIsSuccessful();
        $this->assertSame('160.00', $this->responseData()['data']['price_per_night']);

        $this->client->request('DELETE', "/api/admin/seasons/{$seasonId}");
        $this->assertResponseIsSuccessful();
        $this->assertTrue($this->responseData()['success']);

        $this->client->request('GET', "/api/admin/rooms/{$roomId}/seasons");
        $this->assertCount(0, $this->responseData()['data']);
    }

    public function testSeasonMinStayNightsAndRoomDefaultMinStayCanBeManaged(): void
    {
        $room = $this->createRoom();
        $roomId = $room->getId()->toRfc4122();
        $this->loginAdmin();

        $this->requestJson('PATCH', "/api/admin/rooms/{$roomId}", ['defaultMinStayNights' => 2]);
        $this->assertResponseIsSuccessful();
        $this->assertSame(2, $this->responseData()['data']['default_min_stay_nights']);

        $this->requestJson('POST', "/api/admin/rooms/{$roomId}/seasons", [
            'name' => 'Hauptsaison', 'startDate' => '2031-07-01', 'endDate' => '2031-08-31',
            'pricePerNight' => '155.00', 'minStayNights' => 7,
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $seasonId = $this->responseData()['data']['id'];
        $this->assertSame(7, $this->responseData()['data']['min_stay_nights']);

        $this->requestJson('PATCH', "/api/admin/seasons/{$seasonId}", ['minStayNights' => null]);
        $this->assertResponseIsSuccessful();
        $this->assertNull($this->responseData()['data']['min_stay_nights']);

        $this->requestJson('POST', "/api/admin/rooms/{$roomId}/seasons", [
            'name' => 'Ungültig', 'startDate' => '2031-09-01', 'endDate' => '2031-09-30',
            'pricePerNight' => '100.00', 'minStayNights' => 0,
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertSame('VALIDATION_ERROR', $this->responseData()['error']);
    }

    public function testOverlappingSeasonIsRejected(): void
    {
        $room = $this->createRoom();
        $roomId = $room->getId()->toRfc4122();
        $this->loginAdmin();

        $this->requestJson('POST', "/api/admin/rooms/{$roomId}/seasons", [
            'name' => 'Vorsaison', 'startDate' => '2031-05-01', 'endDate' => '2031-06-30', 'pricePerNight' => '110.00',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->requestJson('POST', "/api/admin/rooms/{$roomId}/seasons", [
            'name' => 'Overlap', 'startDate' => '2031-06-15', 'endDate' => '2031-07-15', 'pricePerNight' => '120.00',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertSame('SEASON_OVERLAP', $this->responseData()['error']);
    }

    public function testAdjacentSeasonIsAllowed(): void
    {
        $room = $this->createRoom();
        $roomId = $room->getId()->toRfc4122();
        $this->loginAdmin();

        $this->requestJson('POST', "/api/admin/rooms/{$roomId}/seasons", [
            'name' => 'Nebensaison', 'startDate' => '2031-01-01', 'endDate' => '2031-03-31', 'pricePerNight' => '90.00',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        // Grenzt direkt an (Abreise 31.03., Anreise 31.03. ist letzte Übernachtung -> 01.04. beginnt am Folgetag)
        $this->requestJson('POST', "/api/admin/rooms/{$roomId}/seasons", [
            'name' => 'Vorsaison', 'startDate' => '2031-04-01', 'endDate' => '2031-05-31', 'pricePerNight' => '110.00',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }

    public function testSeasonValidationRejectsReversedDates(): void
    {
        $room = $this->createRoom();
        $this->loginAdmin();

        $this->requestJson('POST', '/api/admin/rooms/' . $room->getId()->toRfc4122() . '/seasons', [
            'name' => 'Kaputt', 'startDate' => '2031-08-31', 'endDate' => '2031-07-01', 'pricePerNight' => '100.00',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testSeasonAcrossYearBoundaryIsAllowed(): void
    {
        $room = $this->createRoom();
        $this->loginAdmin();

        $this->requestJson('POST', '/api/admin/rooms/' . $room->getId()->toRfc4122() . '/seasons', [
            'name' => 'Feiertage', 'startDate' => '2031-12-20', 'endDate' => '2032-01-06', 'pricePerNight' => '140.00',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
    }
}
