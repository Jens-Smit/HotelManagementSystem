<?php

namespace App\Entity;

use App\Enum\ServicePricingType;
use App\Repository\BookingServiceRepository;
use Doctrine\ORM\Mapping as ORM;
use OpenApi\Attributes as OA;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: BookingServiceRepository::class)]
#[ORM\Table(name: 'booking_services')]
#[ORM\Index(columns: ['booking_id'], name: 'idx_booking_service_booking')]
#[OA\Schema(
    description: "Gewählter Service einer Buchung mit eingefrorenem Preis zum Buchungszeitpunkt",
    required: ['booking', 'serviceName', 'pricingType', 'unitPrice', 'quantity', 'totalPrice']
)]
class BookingService
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[OA\Property(description: "Eindeutige UUID des Buchungs-Service", type: "string", format: "uuid")]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(targetEntity: Booking::class, inversedBy: 'bookingServices')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotBlank]
    private Booking $booking;

    #[ORM\ManyToOne(targetEntity: Service::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Service $service = null;

    #[ORM\Column(type: 'string', length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[OA\Property(description: "Name des Services zum Buchungszeitpunkt", example: "Frühstück")]
    private string $serviceName;

    #[ORM\Column(type: 'string', length: 40, enumType: ServicePricingType::class)]
    #[OA\Property(description: "Preislogik zum Buchungszeitpunkt", type: "string", example: "per_person_per_night")]
    private ServicePricingType $pricingType;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero]
    #[OA\Property(description: "Eingefrorener Einzelpreis (pro Person/Nacht bzw. pro Einheit je nach Preislogik)", type: "number", format: "float", example: 12.50)]
    private string $unitPrice;

    #[ORM\Column(type: 'integer')]
    #[Assert\NotBlank]
    #[Assert\Positive]
    #[OA\Property(description: "Anzahl der verrechneten Einheiten (Personen, Nächte oder 1 je nach Preislogik)", type: "integer", example: 2)]
    private int $quantity;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero]
    #[OA\Property(description: "Eingefrorener Gesamtpreis des Services für diese Buchung", type: "number", format: "float", example: 125.00)]
    private string $totalPrice;

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getBooking(): Booking
    {
        return $this->booking;
    }

    public function setBooking(Booking $booking): static
    {
        $this->booking = $booking;

        return $this;
    }

    public function getService(): ?Service
    {
        return $this->service;
    }

    public function setService(?Service $service): static
    {
        $this->service = $service;

        return $this;
    }

    public function getServiceName(): string
    {
        return $this->serviceName;
    }

    public function setServiceName(string $serviceName): static
    {
        $this->serviceName = $serviceName;

        return $this;
    }

    public function getPricingType(): ServicePricingType
    {
        return $this->pricingType;
    }

    public function setPricingType(ServicePricingType $pricingType): static
    {
        $this->pricingType = $pricingType;

        return $this;
    }

    public function getUnitPrice(): string
    {
        return $this->unitPrice;
    }

    public function setUnitPrice(string $unitPrice): static
    {
        $this->unitPrice = $unitPrice;

        return $this;
    }

    public function getQuantity(): int
    {
        return $this->quantity;
    }

    public function setQuantity(int $quantity): static
    {
        $this->quantity = $quantity;

        return $this;
    }

    public function getTotalPrice(): string
    {
        return $this->totalPrice;
    }

    public function setTotalPrice(string $totalPrice): static
    {
        $this->totalPrice = $totalPrice;

        return $this;
    }
}
