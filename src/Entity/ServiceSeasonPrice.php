<?php

namespace App\Entity;

use App\Repository\ServiceSeasonPriceRepository;
use Doctrine\ORM\Mapping as ORM;
use OpenApi\Attributes as OA;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ServiceSeasonPriceRepository::class)]
#[ORM\Table(name: 'service_season_prices')]
#[ORM\UniqueConstraint(name: 'unique_service_season', columns: ['service_id', 'season_price_id'])]
#[OA\Schema(
    description: "Saisonabhängiger Preis-Override für einen Service innerhalb einer Saisonzeit",
    required: ['service', 'seasonPrice', 'price']
)]
class ServiceSeasonPrice
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[OA\Property(description: "Eindeutige UUID des Preis-Overrides", type: "string", format: "uuid")]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(targetEntity: Service::class, inversedBy: 'seasonPriceOverrides')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotBlank]
    private Service $service;

    #[ORM\ManyToOne(targetEntity: SeasonPrice::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotBlank]
    private SeasonPrice $seasonPrice;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero]
    #[OA\Property(description: "Preis des Services innerhalb der Saisonzeit (Bedeutung abhängig von der Preislogik)", type: "number", format: "float", example: 15.00)]
    private string $price;

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getService(): Service
    {
        return $this->service;
    }

    public function setService(Service $service): static
    {
        $this->service = $service;

        return $this;
    }

    public function getSeasonPrice(): SeasonPrice
    {
        return $this->seasonPrice;
    }

    public function setSeasonPrice(SeasonPrice $seasonPrice): static
    {
        $this->seasonPrice = $seasonPrice;

        return $this;
    }

    public function getPrice(): string
    {
        return $this->price;
    }

    public function setPrice(string $price): static
    {
        $this->price = $price;

        return $this;
    }
}
