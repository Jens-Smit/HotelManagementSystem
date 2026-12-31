<?php

namespace App\Entity;

use App\Repository\SeasonPriceRepository;
use Doctrine\ORM\Mapping as ORM;
use OpenApi\Attributes as OA;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: SeasonPriceRepository::class)]
#[ORM\Table(name: 'season_prices')]
#[ORM\Index(columns: ['room_id', 'start_date', 'end_date'], name: 'idx_season_room_dates')]
#[ORM\UniqueConstraint(name: 'unique_season_range', columns: ['room_id', 'start_date', 'end_date'])]
#[OA\Schema(
    description: "Saisonzeit mit abweichendem Preis pro Nacht für eine Ferienwohnung",
    required: ['room', 'name', 'startDate', 'endDate', 'pricePerNight']
)]
class SeasonPrice
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[OA\Property(description: "Eindeutige UUID der Saisonzeit", type: "string", format: "uuid")]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(targetEntity: Room::class, inversedBy: 'seasonPrices')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotBlank]
    private Room $room;

    #[ORM\Column(type: 'string', length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[OA\Property(description: "Name der Saison (z.B. Hauptsaison)", example: "Hauptsaison")]
    private string $name;

    #[ORM\Column(type: 'date')]
    #[Assert\NotBlank]
    #[OA\Property(description: "Erster Übernachtungstag der Saison", type: "string", format: "date", example: "2027-07-01")]
    private \DateTimeInterface $startDate;

    #[ORM\Column(type: 'date')]
    #[Assert\NotBlank]
    #[Assert\GreaterThan(propertyPath: 'startDate')]
    #[OA\Property(description: "Letzter Übernachtungstag der Saison (Abreisetag zählt nicht)", type: "string", format: "date", example: "2027-08-31")]
    private \DateTimeInterface $endDate;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\Positive]
    #[OA\Property(description: "Preis pro Nacht in Euro innerhalb der Saison", type: "number", format: "float", example: 155.00)]
    private string $pricePerNight;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero]
    #[OA\Property(description: "Optionale abweichende Endreinigungsgebühr in Euro", type: "number", format: "float", example: 75.00, nullable: true)]
    private ?string $cleaningFee = null;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero]
    #[OA\Property(description: "Optionaler Aufbettungspreis pro Person und Nacht in Euro innerhalb der Saison (leer = Aufbettungspreis der Wohnung)", type: "number", format: "float", example: 30.00, nullable: true)]
    private ?string $extraBedPrice = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    #[Assert\Positive]
    #[OA\Property(description: "Mindestaufenthalt in Nächten innerhalb der Saison (leer = allgemeiner Mindestaufenthalt der Wohnung)", type: "integer", example: 7, nullable: true)]
    private ?int $minStayNights = null;

    public function getId(): ?Uuid
    {
        return $this->id;
    }

    public function getRoom(): Room
    {
        return $this->room;
    }

    public function setRoom(Room $room): static
    {
        $this->room = $room;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): static
    {
        $this->name = $name;

        return $this;
    }

    public function getStartDate(): \DateTimeInterface
    {
        return $this->startDate;
    }

    public function setStartDate(\DateTimeInterface $startDate): static
    {
        $this->startDate = $startDate;

        return $this;
    }

    public function getEndDate(): \DateTimeInterface
    {
        return $this->endDate;
    }

    public function setEndDate(\DateTimeInterface $endDate): static
    {
        $this->endDate = $endDate;

        return $this;
    }

    public function getPricePerNight(): string
    {
        return $this->pricePerNight;
    }

    public function setPricePerNight(string $pricePerNight): static
    {
        $this->pricePerNight = $pricePerNight;

        return $this;
    }

    public function getCleaningFee(): ?string
    {
        return $this->cleaningFee;
    }

    public function setCleaningFee(?string $cleaningFee): static
    {
        $this->cleaningFee = $cleaningFee;

        return $this;
    }

    public function getExtraBedPrice(): ?string
    {
        return $this->extraBedPrice;
    }

    public function setExtraBedPrice(?string $extraBedPrice): static
    {
        $this->extraBedPrice = $extraBedPrice;

        return $this;
    }

    public function getMinStayNights(): ?int
    {
        return $this->minStayNights;
    }

    public function setMinStayNights(?int $minStayNights): static
    {
        $this->minStayNights = $minStayNights;

        return $this;
    }

    public function contains(\DateTimeInterface $date): bool
    {
        $date = \DateTime::createFromInterface($date);
        $start = \DateTime::createFromInterface($this->startDate)->setTime(0, 0);
        $end = \DateTime::createFromInterface($this->endDate)->setTime(0, 0);

        return $date >= $start && $date <= $end;
    }
}
