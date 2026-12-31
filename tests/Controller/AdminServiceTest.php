<?php
declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Room;

use Symfony\Component\HttpFoundation\Response;

class AdminServiceTest extends AdminApiTestCase
{
    public function testAdminCanCreateListUpdateAndDeleteServices(): void
    {
        $this->loginAdmin();

        $this->requestJson('POST', '/api/admin/services', [
            'name' => 'Frühstück',
            'description' => 'Reichhaltiges Frühstück mit regionalen Produkten',
            'pricingType' => 'per_person_per_night',
            'basePrice' => '12.50',
            'isRequired' => false,
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $data = $this->responseData();
        $this->assertTrue($data['success']);
        $serviceId = $data['data']['id'];
        $this->assertSame('pro Person / Nacht', $data['data']['pricing_type_label']);
        $this->assertFalse($data['data']['is_required']);

        $this->client->request('GET', '/api/admin/services');
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $this->responseData()['data']);

        $this->requestJson('PATCH', "/api/admin/services/{$serviceId}", [
            'basePrice' => '14.00',
            'isRequired' => true,
        ]);
        $this->assertResponseIsSuccessful();
        $data = $this->responseData();
        $this->assertSame('14.00', $data['data']['base_price']);
        $this->assertTrue($data['data']['is_required']);

        $this->client->request('DELETE', "/api/admin/services/{$serviceId}");
        $this->assertResponseIsSuccessful();

        $this->client->request('GET', '/api/admin/services');
        $this->assertCount(0, $this->responseData()['data']);
    }

    public function testInvalidPricingTypeIsRejected(): void
    {
        $this->loginAdmin();

        $this->requestJson('POST', '/api/admin/services', [
            'name' => 'Ungültig',
            'pricingType' => 'per_dog',
            'basePrice' => '10.00',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertSame('VALIDATION_ERROR', $this->responseData()['error']);
    }

    public function testServiceCanBeAssignedToAndRemovedFromRoom(): void
    {
        $room = $this->createRoom();
        $roomId = $room->getId()->toRfc4122();
        $this->loginAdmin();

        $this->requestJson('POST', '/api/admin/services', [
            'name' => 'Hund',
            'pricingType' => 'per_accommodation_per_night',
            'basePrice' => '8.00',
        ]);
        $serviceId = $this->responseData()['data']['id'];

        $this->requestJson('POST', "/api/admin/rooms/{$roomId}/services", ['service_id' => $serviceId]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);

        $this->requestJson('POST', "/api/admin/rooms/{$roomId}/services", ['service_id' => $serviceId]);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertSame('ALREADY_ASSIGNED', $this->responseData()['error']);

        $this->client->request('GET', "/api/admin/rooms/{$roomId}/services");
        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $this->responseData()['data']);
        $this->assertSame('Hund', $this->responseData()['data'][0]['name']);

        $this->client->request('DELETE', "/api/admin/rooms/{$roomId}/services/{$serviceId}");
        $this->assertResponseIsSuccessful();

        $this->client->request('GET', "/api/admin/rooms/{$roomId}/services");
        $this->assertCount(0, $this->responseData()['data']);
    }

    public function testSeasonPriceOverrideCanBeSetAndRemoved(): void
    {
        $room = $this->createRoom();
        $roomId = $room->getId()->toRfc4122();
        $this->loginAdmin();

        $this->requestJson('POST', "/api/admin/rooms/{$roomId}/seasons", [
            'name' => 'Hauptsaison',
            'startDate' => '2031-07-01',
            'endDate' => '2031-08-31',
            'pricePerNight' => '155.00',
        ]);
        $seasonId = $this->responseData()['data']['id'];

        $this->requestJson('POST', '/api/admin/services', [
            'name' => 'Frühstück',
            'pricingType' => 'per_person_per_night',
            'basePrice' => '12.50',
        ]);
        $serviceId = $this->responseData()['data']['id'];

        $this->requestJson('PUT', "/api/admin/services/{$serviceId}/overrides/{$seasonId}", ['price' => '15.00']);
        $this->assertResponseIsSuccessful();
        $data = $this->responseData();
        $this->assertSame('15.00', $data['data']['price']);
        $this->assertSame('Hauptsaison', $data['data']['season_name']);

        $this->client->request('GET', "/api/admin/services/{$serviceId}/overrides");
        $this->assertCount(1, $this->responseData()['data']);

        $this->client->request('DELETE', "/api/admin/services/{$serviceId}/overrides/{$seasonId}");
        $this->assertResponseIsSuccessful();

        $this->client->request('GET', "/api/admin/services/{$serviceId}/overrides");
        $this->assertCount(0, $this->responseData()['data']);
    }

    public function testRoomExtraBedsCanBeManaged(): void
    {
        $room = $this->createRoom();
        $roomId = $room->getId()->toRfc4122();
        $this->loginAdmin();

        $this->requestJson('PATCH', "/api/admin/rooms/{$roomId}", [
            'extraBeds' => 2,
            'extraBedPrice' => '25.00',
        ]);
        $this->assertResponseIsSuccessful();
        $data = $this->responseData()['data'];
        $this->assertSame(2, $data['extra_beds']);
        $this->assertSame('25.00', $data['extra_bed_price']);

        $this->requestJson('PATCH', "/api/admin/rooms/{$roomId}", ['extraBeds' => 11]);
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        $this->assertSame('VALIDATION_ERROR', $this->responseData()['error']);
    }

    public function testSeasonExtraBedPriceCanBeManaged(): void
    {
        $room = $this->createRoom();
        $roomId = $room->getId()->toRfc4122();
        $this->loginAdmin();

        $this->requestJson('POST', "/api/admin/rooms/{$roomId}/seasons", [
            'name' => 'Hauptsaison',
            'startDate' => '2031-07-01',
            'endDate' => '2031-08-31',
            'pricePerNight' => '155.00',
            'extraBedPrice' => '30.00',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $seasonId = $this->responseData()['data']['id'];
        $this->assertSame('30.00', $this->responseData()['data']['extra_bed_price']);

        $this->requestJson('PATCH', "/api/admin/seasons/{$seasonId}", ['extraBedPrice' => '32.50']);
        $this->assertResponseIsSuccessful();
        $this->assertSame('32.50', $this->responseData()['data']['extra_bed_price']);

        $this->requestJson('PATCH', "/api/admin/seasons/{$seasonId}", ['extraBedPrice' => null]);
        $this->assertResponseIsSuccessful();
        $this->assertNull($this->responseData()['data']['extra_bed_price']);
    }

    protected function createRoom(string $name = 'Wohnung Test', string $slug = 'wohnung-test', bool $active = true): Room
    {
        $room = parent::createRoom($name, $slug, $active);
        $room->setExtraBeds(2);
        $room->setExtraBedPrice('25.00');
        $this->client->getContainer()->get('doctrine')->getManager()->flush();

        return $room;
    }
}
