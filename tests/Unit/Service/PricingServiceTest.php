<?php
declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Entity\Room;
use App\Entity\SeasonPrice;
use App\Entity\Service;
use App\Entity\ServiceSeasonPrice;
use App\Enum\ServicePricingType;
use App\Repository\SeasonPriceRepository;
use App\Repository\ServiceSeasonPriceRepository;
use App\Service\PricingService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PricingServiceTest extends TestCase
{
    private SeasonPriceRepository&MockObject $repository;
    private ServiceSeasonPriceRepository&MockObject $overrideRepository;
    private PricingService $service;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(SeasonPriceRepository::class);
        $this->overrideRepository = $this->createMock(ServiceSeasonPriceRepository::class);
        $this->service = new PricingService($this->repository, $this->overrideRepository);
    }

    public function testFallsBackToBasePriceWithoutSeasons(): void
    {
        $room = $this->room('100.00', '50.00');
        $this->repository->method('findForRange')->willReturn([]);

        $total = $this->service->totalPrice($room, new \DateTimeImmutable('2031-06-01'), new \DateTimeImmutable('2031-06-04'));

        // 3 Nächte à 100 € + 50 € Reinigung
        $this->assertSame(350.0, $total);
    }

    public function testAppliesSeasonPricesPerNight(): void
    {
        $room = $this->room('100.00', '50.00');
        $season = $this->season('Hauptsaison', '2031-06-01', '2031-06-15', '150.00');
        $this->repository->method('findForRange')->willReturn([$season]);

        $prices = $this->service->nightlyPrices($room, new \DateTimeImmutable('2031-06-14'), new \DateTimeImmutable('2031-06-17'));
        $this->assertSame(150.0, $prices['2031-06-14']['price']);
        $this->assertSame('Hauptsaison', $prices['2031-06-14']['season']);
        // Saison-Ende ist der letzte Übernachtungstag
        $this->assertSame(150.0, $prices['2031-06-15']['price']);
        $this->assertSame('Hauptsaison', $prices['2031-06-15']['season']);
        // Danach gilt basePrice
        $this->assertSame(100.0, $prices['2031-06-16']['price']);
        $this->assertNull($prices['2031-06-16']['season']);
    }

    public function testPriceAcrossSeasonBoundary(): void
    {
        $room = $this->room('100.00', '50.00');
        $season = $this->season('Hauptsaison', '2031-07-01', '2031-07-15', '160.00');
        $this->repository->method('findForRange')->willReturn([$season]);

        // 30.06. Basispreis, 01.+02.07. Saisonpreis; Abreise 03.07. zählt nicht
        $total = $this->service->totalPrice($room, new \DateTimeImmutable('2031-06-30'), new \DateTimeImmutable('2031-07-03'));

        $this->assertSame(100.0 + 160.0 * 2 + 50.0, $total);
    }

    public function testSeasonEndIsLastNightAndCheckoutDoesNotCount(): void
    {
        $room = $this->room('100.00', '50.00');
        $season = $this->season('Saison', '2031-05-01', '2031-05-03', '200.00', '90.00');
        $this->repository->method('findForRange')->willReturn([$season]);

        // Anreise 04.05. = Tag nach Saison-Ende -> basePrice, Saison-Reinigung greift nicht
        $total = $this->service->totalPrice($room, new \DateTimeImmutable('2031-05-04'), new \DateTimeImmutable('2031-05-06'));
        $this->assertSame(100.0 * 2 + 50.0, $total);

        // Anreise am letzten Saison-Tag -> Saison-Preis und Saison-Reinigung greifen
        $total = $this->service->totalPrice($room, new \DateTimeImmutable('2031-05-03'), new \DateTimeImmutable('2031-05-05'));
        $this->assertSame(200.0 + 100.0 + 90.0, $total);
    }

    public function testStaySpansTwoAdjacentSeasons(): void
    {
        $room = $this->room('100.00', '50.00');
        $first = $this->season('Nebensaison', '2031-07-01', '2031-07-05', '150.00');
        $second = $this->season('Hauptsaison', '2031-07-06', '2031-07-10', '180.00');
        $this->repository->method('findForRange')->willReturn([$first, $second]);

        $prices = $this->service->nightlyPrices($room, new \DateTimeImmutable('2031-07-04'), new \DateTimeImmutable('2031-07-08'));

        $this->assertSame(150.0, $prices['2031-07-04']['price']);
        $this->assertSame(150.0, $prices['2031-07-05']['price']);
        $this->assertSame(180.0, $prices['2031-07-06']['price']);
        $this->assertSame(180.0, $prices['2031-07-07']['price']);

        $total = $this->service->totalPrice($room, new \DateTimeImmutable('2031-07-04'), new \DateTimeImmutable('2031-07-08'));
        $this->assertSame(150.0 * 2 + 180.0 * 2 + 50.0, $total);
    }

    public function testStayBeginsOnBasePriceThenEntersSeason(): void
    {
        $room = $this->room('100.00', '50.00');
        $season = $this->season('Saison', '2031-07-03', '2031-07-10', '160.00', '90.00');
        $this->repository->method('findForRange')->willReturn([$season]);

        $prices = $this->service->nightlyPrices($room, new \DateTimeImmutable('2031-07-01'), new \DateTimeImmutable('2031-07-05'));
        $this->assertSame(100.0, $prices['2031-07-01']['price']);
        $this->assertNull($prices['2031-07-01']['season']);
        $this->assertSame(160.0, $prices['2031-07-03']['price']);
        $this->assertSame('Saison', $prices['2031-07-03']['season']);

        // Erste Übernachtung liegt nicht in der Saison -> Basis-Reinigung, nicht die der Saison
        $total = $this->service->totalPrice($room, new \DateTimeImmutable('2031-07-01'), new \DateTimeImmutable('2031-07-05'));
        $this->assertSame(100.0 * 2 + 160.0 * 2 + 50.0, $total);
    }

    public function testOverlappingSeasonsResolveToLatestStartRegardlessOfOrder(): void
    {
        $room = $this->room('100.00', '50.00');
        $broad = $this->season('Breit', '2031-07-01', '2031-07-31', '120.00');
        $specific = $this->season('Spezifisch', '2031-07-05', '2031-07-10', '200.00', '90.00');

        $this->repository->method('findForRange')->willReturn([$broad, $specific]);
        $broadFirst = $this->service->nightlyPrices($room, new \DateTimeImmutable('2031-07-06'), new \DateTimeImmutable('2031-07-08'));

        $this->repository = $this->createMock(SeasonPriceRepository::class);
        $this->repository->method('findForRange')->willReturn([$specific, $broad]);
        $service = new PricingService($this->repository, $this->overrideRepository);
        $specificFirst = $service->nightlyPrices($room, new \DateTimeImmutable('2031-07-06'), new \DateTimeImmutable('2031-07-08'));

        $this->assertSame('Spezifisch', $broadFirst['2031-07-06']['season']);
        $this->assertSame(200.0, $broadFirst['2031-07-06']['price']);
        foreach ($specificFirst as $day => $night) {
            $this->assertSame($broadFirst[$day]['price'], $night['price']);
            $this->assertSame($broadFirst[$day]['season'], $night['season']);
        }
    }

    public function testOverlappingSeasonsCleaningFeeUsesMostSpecificSeason(): void
    {
        $room = $this->room('100.00', '50.00');
        $broad = $this->season('Breit', '2031-07-01', '2031-07-31', '120.00');
        $specific = $this->season('Spezifisch', '2031-07-05', '2031-07-10', '200.00', '90.00');

        $this->repository->method('findForRange')->willReturn([$broad, $specific]);

        // Anreise innerhalb der spezifischen Saison -> deren Endreinigung
        $this->assertSame(90.0, $this->service->effectiveCleaningFee($room, new \DateTimeImmutable('2031-07-06'), [$broad, $specific]));
        // Anreise in der breiten, vor der spezifischen Saison -> Raum-Reinigung (breit hat keinen Override)
        $this->assertSame(50.0, $this->service->effectiveCleaningFee($room, new \DateTimeImmutable('2031-07-02'), [$broad, $specific]));
    }

    public function testPriceSegmentsCollapsesUniformNights(): void
    {
        $room = $this->room('100.00', '50.00');
        $this->repository->method('findForRange')->willReturn([]);

        $prices = $this->service->nightlyPrices($room, new \DateTimeImmutable('2031-06-01'), new \DateTimeImmutable('2031-06-04'));

        $this->assertSame([
            ['price' => 100.0, 'season' => null, 'nights' => 3],
        ], $this->service->priceSegments($prices));
    }

    public function testPriceSegmentsSplitsPriceChanges(): void
    {
        $room = $this->room('90.00', '65.00');
        $season = $this->season('Silvester', '2031-12-30', '2031-12-30', '105.00');
        $this->repository->method('findForRange')->willReturn([$season]);

        $prices = $this->service->nightlyPrices($room, new \DateTimeImmutable('2031-12-30'), new \DateTimeImmutable('2032-01-06'));

        $this->assertSame([
            ['price' => 105.0, 'season' => 'Silvester', 'nights' => 1],
            ['price' => 90.0, 'season' => null, 'nights' => 6],
        ], $this->service->priceSegments($prices));

        // 1 x 105 € + 6 x 90 € = 645 € Übernachtungspreis
        $this->assertSame(645.0, array_sum(array_map(
            fn (array $segment) => $segment['price'] * $segment['nights'],
            $this->service->priceSegments($prices)
        )));
    }

    public function testExtraBedPriceFallsBackToRoomPrice(): void
    {
        $room = $this->room('100.00', '50.00');
        $room->setExtraBeds(2);
        $room->setExtraBedPrice('25.00');
        $this->repository->method('findForRange')->willReturn([]);

        $this->assertSame(25.0, $this->service->extraBedPriceForNight($room, new \DateTimeImmutable('2031-06-01')));
        $this->assertSame(0.0, $this->service->extraBedPriceForNight($this->room('100.00', null), new \DateTimeImmutable('2031-06-01')));
    }

    public function testExtraBedPriceSeasonOverridesRoomPrice(): void
    {
        $room = $this->room('100.00', '50.00');
        $room->setExtraBeds(2);
        $room->setExtraBedPrice('25.00');
        $season = $this->season('Hauptsaison', '2031-07-01', '2031-07-15', '150.00');
        $season->setExtraBedPrice('35.00');
        $this->repository->method('findForRange')->willReturn([$season]);

        $this->assertSame(35.0, $this->service->extraBedPriceForNight($room, new \DateTimeImmutable('2031-07-05')));
        $this->assertSame(25.0, $this->service->extraBedPriceForNight($room, new \DateTimeImmutable('2031-06-05')));
    }

    public function testExtraBedTotalAcrossSeasonBoundary(): void
    {
        $room = $this->room('100.00', '50.00');
        $room->setExtraBeds(2);
        $room->setExtraBedPrice('25.00');
        $season = $this->season('Hauptsaison', '2031-07-01', '2031-07-15', '150.00');
        $season->setExtraBedPrice('35.00');
        $this->repository->method('findForRange')->willReturn([$season]);

        // 2 Aufbettungen, 30.06. Basis (25 €) + 01.07. Saison (35 €)
        $total = $this->service->extraBedTotal($room, new \DateTimeImmutable('2031-06-30'), new \DateTimeImmutable('2031-07-02'), 2);

        $this->assertSame(25.0 * 2 + 35.0 * 2, $total);
    }

    public function testServiceTotalsForAllPricingTypes(): void
    {
        $room = $this->room('100.00', '50.00');
        $this->repository->method('findForRange')->willReturn([]);
        $this->overrideRepository->method('findForService')->willReturn([]);

        $perPersonPerNight = $this->service(ServicePricingType::PerPersonPerNight, '12.50');
        $total = $this->service->serviceTotal($perPersonPerNight, $room, new \DateTimeImmutable('2031-06-01'), new \DateTimeImmutable('2031-06-04'), 2);
        $this->assertSame(12.5 * 2 * 3, $total['total']);
        $this->assertSame(6, $total['quantity']);

        $perPerson = $this->service(ServicePricingType::PerPerson, '20.00');
        $total = $this->service->serviceTotal($perPerson, $room, new \DateTimeImmutable('2031-06-01'), new \DateTimeImmutable('2031-06-04'), 3);
        $this->assertSame(60.0, $total['total']);
        $this->assertSame(3, $total['quantity']);

        $perAccommodationPerNight = $this->service(ServicePricingType::PerAccommodationPerNight, '10.00');
        $total = $this->service->serviceTotal($perAccommodationPerNight, $room, new \DateTimeImmutable('2031-06-01'), new \DateTimeImmutable('2031-06-04'), 2);
        $this->assertSame(30.0, $total['total']);
        $this->assertSame(3, $total['quantity']);

        $perAccommodation = $this->service(ServicePricingType::PerAccommodation, '45.00');
        $total = $this->service->serviceTotal($perAccommodation, $room, new \DateTimeImmutable('2031-06-01'), new \DateTimeImmutable('2031-06-04'), 2);
        $this->assertSame(45.0, $total['total']);
        $this->assertSame(1, $total['quantity']);
    }

    public function testServiceSeasonOverrideBeatsBasePrice(): void
    {
        $room = $this->room('100.00', '50.00');
        $season = $this->season('Hauptsaison', '2031-07-01', '2031-07-15', '150.00');
        $this->repository->method('findForRange')->willReturn([$season]);

        $service = $this->service(ServicePricingType::PerPersonPerNight, '12.50');
        $override = new ServiceSeasonPrice();
        $override->setService($service);
        $override->setSeasonPrice($season);
        $override->setPrice('15.00');
        $this->overrideRepository->method('findForService')->willReturn([$override]);

        // Erste Übernachtung liegt in der Saison -> Override
        $total = $this->service->serviceTotal($service, $room, new \DateTimeImmutable('2031-07-05'), new \DateTimeImmutable('2031-07-08'), 2);
        $this->assertSame(15.0, $total['unit_price']);
        $this->assertSame(15.0 * 2 * 3, $total['total']);

        // Ohne Override in der gleichen Saison würde der Basispreis gelten
        $this->overrideRepository = $this->createMock(ServiceSeasonPriceRepository::class);
        $this->overrideRepository->method('findForService')->willReturn([]);
        $service2 = new PricingService($this->repository, $this->overrideRepository);
        $total = $service2->serviceTotal($service, $room, new \DateTimeImmutable('2031-07-05'), new \DateTimeImmutable('2031-07-08'), 2);
        $this->assertSame(12.5, $total['unit_price']);
    }

    public function testTotalCapacityIncludesExtraBeds(): void
    {
        $room = $this->room('100.00', '50.00');
        $this->assertSame(4, $this->service->totalCapacity($room));

        $room->setExtraBeds(2);
        $this->assertSame(6, $this->service->totalCapacity($room));
    }

    private function service(ServicePricingType $pricingType, string $basePrice): Service
    {
        $service = new Service();
        $service->setName('Service ' . uniqid());
        $service->setPricingType($pricingType);
        $service->setBasePrice($basePrice);

        return $service;
    }

    private function room(string $basePrice, ?string $cleaningFee): Room
    {
        $room = new Room();
        $room->setName('R');
        $room->setSlug('r-' . uniqid());
        $room->setCapacity(4);
        $room->setBasePrice($basePrice);
        $room->setCleaningFee($cleaningFee);
        $room->setIsActive(true);

        return $room;
    }

    private function season(string $name, string $start, string $end, string $price, ?string $cleaningFee = null): SeasonPrice
    {
        $season = new SeasonPrice();
        $season->setName($name);
        $season->setStartDate(new \DateTime($start));
        $season->setEndDate(new \DateTime($end));
        $season->setPricePerNight($price);
        $season->setCleaningFee($cleaningFee);

        return $season;
    }
}
