<?php

namespace App\Entity;

use App\Enum\ServicePricingType;
use App\Repository\ServiceRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use OpenApi\Attributes as OA;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ServiceRepository::class)]
#[ORM\Table(name: 'services')]
#[OA\Schema(
    description: "Globaler Service-Katalog (z.B. Frühstück, Haustier, Wäscheservice) mit Preislogik",
    required: ['name', 'pricingType', 'basePrice', 'isRequired', 'isActive']
)]
class Service
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[OA\Property(description: "Eindeutige UUID des Services", type: "string", format: "uuid")]
    private ?Uuid $id = null;

    #[ORM\Column(type: 'string', length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[OA\Property(description: "Name des Services", example: "Frühstück")]
    private string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    #[OA\Property(description: "Individueller Servicetext für die Anzeige beim Gast", type: "string", nullable: true)]
    private ?string $description = null;

    #[ORM\Column(type: 'string', length: 40, enumType: ServicePricingType::class)]
    #[Assert\NotBlank]
    #[OA\Property(description: "Preislogik des Services", type: "string", enum: [
        ServicePricingType::PerPersonPerNight,
        ServicePricingType::PerPerson,
        ServicePricingType::PerAccommodationPerNight,
        ServicePricingType::PerAccommodation,
    ], example: "per_person_per_night")]
    private ServicePricingType $pricingType;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero]
    #[OA\Property(description: "Basispreis des Services (Bedeutung abhängig von der Preislogik)", type: "number", format: "float", example: 12.50)]
    private string $basePrice;

    #[ORM\Column(type: 'boolean')]
    #[OA\Property(description: "Pflichtservice: wird jeder Buchung automatisch hinzugefügt", type: "boolean", example: false)]
    private bool $isRequired = false;

    #[ORM\Column(type: 'boolean')]
    #[OA\Property(description: "Gibt an, ob der Service aktiv und buchbar ist", type: "boolean", example: true)]
    private bool $isActive = true;

    #[ORM\Column(type: 'datetime')]
    #[OA\Property(description: "Erstellungszeitpunkt des Datensatzes", type: "string", format: "date-time")]
    private \DateTimeInterface $createdAt;

    #[ORM\Column(type: 'datetime')]
    #[OA\Property(description: "Zeitpunkt der letzten Aktualisierung des Datensatzes", type: "string", format: "date-time")]
    private \DateTimeInterface $updatedAt;

    #[ORM\OneToMany(mappedBy: 'service', targetEntity: RoomService::class, orphanRemoval: true)]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private Collection $roomServices;

    #[ORM\OneToMany(mappedBy: 'service', targetEntity: ServiceSeasonPrice::class, orphanRemoval: true)]
    private Collection $seasonPriceOverrides;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
        $this->roomServices = new ArrayCollection();
        $this->seasonPriceOverrides = new ArrayCollection();
    }

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getPricingType(): ServicePricingType
    {
        return $this->pricingType;
    }

    public function setPricingType(ServicePricingType $pricingType): static
    {
        $this->pricingType = $pricingType;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getBasePrice(): string
    {
        return $this->basePrice;
    }

    public function setBasePrice(string $basePrice): static
    {
        $this->basePrice = $basePrice;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function isRequired(): bool
    {
        return $this->isRequired;
    }

    public function setIsRequired(bool $isRequired): static
    {
        $this->isRequired = $isRequired;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): static
    {
        $this->isActive = $isActive;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getCreatedAt(): \DateTimeInterface
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeInterface $createdAt): static
    {
        $this->createdAt = $createdAt;

        return $this;
    }

    public function getUpdatedAt(): \DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeInterface $updatedAt): static
    {
        $this->updatedAt = $updatedAt;

        return $this;
    }

    /** @return Collection<int, RoomService> */
    public function getRoomServices(): Collection
    {
        return $this->roomServices;
    }

    public function addRoomService(RoomService $roomService): static
    {
        if (!$this->roomServices->contains($roomService)) {
            $this->roomServices->add($roomService);
            $roomService->setService($this);
        }

        return $this;
    }

    public function removeRoomService(RoomService $roomService): static
    {
        $this->roomServices->removeElement($roomService);

        return $this;
    }

    /** @return Collection<int, ServiceSeasonPrice> */
    public function getSeasonPriceOverrides(): Collection
    {
        return $this->seasonPriceOverrides;
    }

    public function addSeasonPriceOverride(ServiceSeasonPrice $override): static
    {
        if (!$this->seasonPriceOverrides->contains($override)) {
            $this->seasonPriceOverrides->add($override);
            $override->setService($this);
        }

        return $this;
    }

    public function removeSeasonPriceOverride(ServiceSeasonPrice $override): static
    {
        $this->seasonPriceOverrides->removeElement($override);

        return $this;
    }
}
