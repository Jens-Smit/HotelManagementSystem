<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\BookingService;
use App\Entity\Room;
use App\Entity\SeasonPrice;
use App\Entity\Service;
use App\Entity\ServiceSeasonPrice;
use App\Enum\ServicePricingType;
use App\Repository\SeasonPriceRepository;
use App\Repository\ServiceSeasonPriceRepository;

/**
 * Nachtpreise inklusive Saisonzeiten: basePrice als Fallback,
 * Saison-Ende = letzter Übernachtungstag (Abreisetag zählt nicht).
 * Zusätzlich Kalkulation von Aufbettungen (pro Person/Nacht, saisonabhängig)
 * und Services (vier Preislogiken mit saisonabhängigen Overrides).
 */
class PricingService
{
    public function __construct(
        private SeasonPriceRepository $seasonPriceRepository,
        private ServiceSeasonPriceRepository $serviceSeasonPriceRepository,
    ) {}

    /**
     * @param array<SeasonPrice> $seasons Vorab geladene Saisonzeiten des Raums (optional)
     * @return array<string, array{price: float, season: ?string}> Preis je Übernachtungstag (Y-m-d => Info)
     */
    public function nightlyPrices(Room $room, \DateTimeInterface $startDate, \DateTimeInterface $endDate, ?array $seasons = null): array
    {
        $basePrice = (float) $room->getBasePrice();
        $seasons = $seasons ?? $this->seasonPriceRepository->findForRange($room, $startDate, $endDate);

        $prices = [];
        $day = \DateTimeImmutable::createFromInterface($startDate)->setTime(0, 0);
        $end = \DateTimeImmutable::createFromInterface($endDate)->setTime(0, 0);

        while ($day < $end) {
            $season = $this->findSeasonForDate($seasons, $day);
            $prices[$day->format('Y-m-d')] = [
                'price' => $season !== null ? (float) $season->getPricePerNight() : $basePrice,
                'season' => $season?->getName(),
            ];
            $day = $day->modify('+1 day');
        }

        return $prices;
    }

    /**
     * Fasst Nachtpreise zu aufeinanderfolgenden Segmenten mit gleichem Preis
     * und gleicher Saison zusammen, damit Wechsel innerhalb eines Aufenthalts
     * korrekt ausgewiesen werden können.
     *
     * @param array<string, array{price: float, season: ?string}> $nightlyPrices
     * @return list<array{price: float, season: ?string, nights: int}>
     */
    public function priceSegments(array $nightlyPrices): array
    {
        $segments = [];

        foreach ($nightlyPrices as $night) {
            $last = $segments === [] ? null : $segments[\count($segments) - 1];

            if ($last !== null
                && $last['price'] === $night['price']
                && $last['season'] === ($night['season'] ?? null)
            ) {
                ++$segments[\count($segments) - 1]['nights'];
                continue;
            }

            $segments[] = [
                'price' => $night['price'],
                'season' => $night['season'] ?? null,
                'nights' => 1,
            ];
        }

        return $segments;
    }

    /**
     * Gesamtpreis für den Zeitraum inkl. Endreinigung.
     */
    public function totalPrice(Room $room, \DateTimeInterface $startDate, \DateTimeInterface $endDate): float
    {
        $seasons = $this->seasonPriceRepository->findForRange($room, $startDate, $endDate);
        $total = 0.0;

        foreach ($this->nightlyPrices($room, $startDate, $endDate, $seasons) as $night) {
            $total += $night['price'];
        }

        return $total + $this->effectiveCleaningFee($room, $startDate, $seasons);
    }

    /**
     * Endreinigungsgebühr: Saison-Overrides des ersten Übernachtungstags schlagen vor, sonst Room-Wert.
     *
     * @param array<SeasonPrice> $seasons
     */
    public function effectiveCleaningFee(Room $room, \DateTimeInterface $startDate, ?array $seasons = null): float
    {
        $seasons = $seasons ?? $this->seasonPriceRepository->findForRange($room, $startDate, $startDate);
        $firstNight = \DateTimeImmutable::createFromInterface($startDate)->setTime(0, 0);
        $season = $this->findSeasonForDate($seasons, $firstNight);

        if ($season !== null && $season->getCleaningFee() !== null) {
            return (float) $season->getCleaningFee();
        }

        return (float) ($room->getCleaningFee() ?? '0');
    }

    /**
     * Mindestaufenthalt in Nächten: Saison-Override des ersten Übernachtungstags
     * schlägt vor, sonst allgemeiner Mindestaufenthalt der Wohnung.
     */
    public function effectiveMinStayNights(Room $room, \DateTimeInterface $startDate): ?int
    {
        $firstNight = \DateTimeImmutable::createFromInterface($startDate)->setTime(0, 0);
        $season = $this->findSeasonForDate(
            $this->seasonPriceRepository->findForRange($room, $firstNight, $firstNight),
            $firstNight
        );

        if ($season !== null && $season->getMinStayNights() !== null) {
            return $season->getMinStayNights();
        }

        return $room->getDefaultMinStayNights();
    }

    /**
     * Deterministische Saison-Auswahl: bei überlappenden Saisonzeiten
     * gewinnt die später beginnende (spezifischere) Saison, bei gleichem
     * Startdatum die mit dem späteren Enddatum. Das Ergebnis hängt damit
     * nicht von der Reihenfolge ab, in der die Datenbank liefert.
     *
     * @param array<SeasonPrice> $seasons
     */
    private function findSeasonForDate(array $seasons, \DateTimeInterface $date): ?SeasonPrice
    {
        $best = null;

        foreach ($seasons as $season) {
            if (!$season->contains($date)) {
                continue;
            }

            if ($best === null
                || $season->getStartDate() > $best->getStartDate()
                || ($season->getStartDate() == $best->getStartDate()
                    && $season->getEndDate() > $best->getEndDate())
            ) {
                $best = $season;
            }
        }

        return $best;
    }

    /**
     * Aufbettungspreis pro Person und Nacht an einem Datum:
     * Saison-Override schlägt vor, sonst Aufbettungspreis der Wohnung.
     */
    public function extraBedPriceForNight(Room $room, \DateTimeInterface $date, ?array $seasons = null): float
    {
        $night = \DateTimeImmutable::createFromInterface($date)->setTime(0, 0);
        $seasons = $seasons ?? $this->seasonPriceRepository->findForRange($room, $night, $night);
        $season = $this->findSeasonForDate($seasons, $night);

        if ($season !== null && $season->getExtraBedPrice() !== null) {
            return (float) $season->getExtraBedPrice();
        }

        return (float) ($room->getExtraBedPrice() ?? '0');
    }

    /**
     * Gesamtpreis für Aufbettungen über den Zeitraum (pro Person/Nacht,
     * saisonabhängig je Übernachtungstag).
     */
    public function extraBedTotal(Room $room, \DateTimeInterface $startDate, \DateTimeInterface $endDate, int $extraBeds): float
    {
        if ($extraBeds <= 0) {
            return 0.0;
        }

        $seasons = $this->seasonPriceRepository->findForRange($room, $startDate, $endDate);
        $total = 0.0;
        $day = \DateTimeImmutable::createFromInterface($startDate)->setTime(0, 0);
        $end = \DateTimeImmutable::createFromInterface($endDate)->setTime(0, 0);

        while ($day < $end) {
            $total += $this->extraBedPriceForNight($room, $day, $seasons) * $extraBeds;
            $day = $day->modify('+1 day');
        }

        return $total;
    }

    /**
     * Maximale Gesamtzahl Gäste mit Aufbettung: Kapazität plus Aufbettungen.
     */
    public function totalCapacity(Room $room): int
    {
        return $room->getCapacity() + ($room->getExtraBeds() ?? 0);
    }

    /**
     * Effektiver Preis eines Services innerhalb einer Saisonzeit:
     * Saison-Override schlägt vor, sonst Basispreis des Services.
     *
     * @param array<ServiceSeasonPrice>|null $overrides Vorab geladene Overrides des Services
     */
    public function servicePriceForSeason(Service $service, ?SeasonPrice $season, ?array $overrides = null): float
    {
        if ($season === null) {
            return (float) $service->getBasePrice();
        }

        $overrides = $overrides ?? $this->serviceSeasonPriceRepository->findForService($service);

        foreach ($overrides as $override) {
            $overrideSeason = $override->getSeasonPrice();
            $match = $overrideSeason === $season
                || ($overrideSeason->getId() !== null
                    && $season->getId() !== null
                    && $overrideSeason->getId()->equals($season->getId()));

            if ($match) {
                return (float) $override->getPrice();
            }
        }

        return (float) $service->getBasePrice();
    }

    /**
     * Gesamtpreis eines Services für einen Aufenthalt entsprechend seiner Preislogik.
     *
     * @param array<ServiceSeasonPrice>|null $overrides Vorab geladene Overrides des Services
     * @return array{total: float, unit_price: float, quantity: int, pricing_type: ServicePricingType}
     */
    public function serviceTotal(Service $service, Room $room, \DateTimeInterface $startDate, \DateTimeInterface $endDate, int $guests, ?array $overrides = null): array
    {
        $seasons = $this->seasonPriceRepository->findForRange($room, $startDate, $endDate);
        $firstNight = \DateTimeImmutable::createFromInterface($startDate)->setTime(0, 0);
        $season = $this->findSeasonForDate($seasons, $firstNight);
        $unitPrice = $this->servicePriceForSeason($service, $season, $overrides);
        $nights = $this->nightCount($startDate, $endDate);
        $guests = max(1, $guests);

        $quantity = match ($service->getPricingType()) {
            ServicePricingType::PerPersonPerNight => $guests * $nights,
            ServicePricingType::PerPerson => $guests,
            ServicePricingType::PerAccommodationPerNight => $nights,
            ServicePricingType::PerAccommodation => 1,
        };

        return [
            'total' => round($unitPrice * $quantity, 2),
            'unit_price' => $unitPrice,
            'quantity' => $quantity,
            'pricing_type' => $service->getPricingType(),
        ];
    }

    /**
     * Erstellt den Buchungs-Service-Snapshot mit eingefrorenem Preis.
     */
    public function buildBookingService(Service $service, Room $room, \DateTimeInterface $startDate, \DateTimeInterface $endDate, int $guests): BookingService
    {
        $total = $this->serviceTotal($service, $room, $startDate, $endDate, $guests);

        $bookingService = new BookingService();
        $bookingService->setService($service);
        $bookingService->setServiceName($service->getName());
        $bookingService->setPricingType($service->getPricingType());
        $bookingService->setUnitPrice(number_format($total['unit_price'], 2, '.', ''));
        $bookingService->setQuantity($total['quantity']);
        $bookingService->setTotalPrice(number_format($total['total'], 2, '.', ''));

        return $bookingService;
    }

    private function nightCount(\DateTimeInterface $startDate, \DateTimeInterface $endDate): int
    {
        $start = \DateTimeImmutable::createFromInterface($startDate)->setTime(0, 0);
        $end = \DateTimeImmutable::createFromInterface($endDate)->setTime(0, 0);

        return max(1, (int) $start->diff($end)->days);
    }
}
