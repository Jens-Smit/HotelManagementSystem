<?php

namespace App\Entity;

use App\Repository\RoomRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: RoomRepository::class)]
#[ORM\Table(name: 'rooms')]
#[ORM\Index(columns: ['slug'], name: 'idx_room_slug')]
#[ORM\HasLifecycleCallbacks]
#[OA\Schema(
    description: "Repräsentiert ein Hotelzimmer mit allen relevanten Informationen",
    required: ['name', 'slug', 'capacity', 'basePrice']
)]
class Room
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[OA\Property(
        description: "Eindeutige UUID des Hotelzimmers",
        type: "string",
        format: "uuid",
        example: "a1b2c3d4-e5f6-7890-g1h2-i3j4k5l6m7n8"
    )]
    #[Groups(['api'])]
    private ?Uuid $id = null;

    #[ORM\Column(type: 'string', length: 100)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[OA\Property(
        description: "Name des Hotelzimmers (z.B. \"Standard Zimmer\")",
        example: "Standard Zimmer"
    )]
    #[Groups(['api'])]
    private string $name;

    #[ORM\Column(type: 'string', length: 100, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 100)]
    #[OA\Property(
        description: "Eindeutiger Slug für URL-Zwecke",
        example: "standard-zimmer"
    )]
    #[Groups(['api'])]
    private string $slug;

    #[ORM\Column(type: 'integer')]
    #[Assert\NotBlank]
    #[Assert\Range(min: 1, max: 20)]
    #[OA\Property(
        description: "Kapazität des Zimmers (Anzahl der Gäste)",
        example: 2
    )]
    #[Groups(['api'])]
    private int $capacity;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero]
    #[OA\Property(
        description: "Basispreis pro Nacht in Euro",
        type: "number",
        format: "float",
        example: 120.00
    )]
    #[Groups(['api'])]
    private string $basePrice;

    #[ORM\Column(type: 'text', nullable: true)]
    #[OA\Property(
        description: "Kurzbeschreibung der Ferienwohnung für Karten",
        type: "string",
        nullable: true
    )]
    #[Groups(['api'])]
    private ?string $shortDescription = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[OA\Property(
        description: "Ausführliche Beschreibung der Ferienwohnung",
        type: "string",
        nullable: true
    )]
    #[Groups(['api'])]
    private ?string $description = null;

    #[ORM\Column(type: 'json', nullable: true)]
    #[OA\Property(
        description: "Liste der Ausstattungsmerkmale (z.B. WLAN, Küche, etc.)",
        type: "array",
        items: new OA\Items(type: "string"),
        nullable: true
    )]
    #[Groups(['api'])]
    private ?array $amenities = null;

    #[ORM\Column(type: 'json', nullable: true)]
    #[OA\Property(
        description: "Detaillierte Feature-Liste für die Detailansicht",
        type: "array",
        items: new OA\Items(type: "string"),
        nullable: true
    )]
    #[Groups(['api'])]
    private ?array $features = null;

    #[ORM\Column(type: 'json', nullable: true)]
    #[OA\Property(
        description: "Liste der Bild-URLs für die Galerie",
        type: "array",
        items: new OA\Items(type: "string"),
        nullable: true
    )]
    #[Groups(['api'])]
    private ?array $images = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    #[OA\Property(
        description: "Wohnfläche in Quadratmetern",
        type: "integer",
        example: 62,
        nullable: true
    )]
    #[Groups(['api'])]
    private ?int $sizeSqm = null;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero]
    #[OA\Property(
        description: "Einmalige Endreinigungsgebühr in Euro",
        type: "number",
        format: "float",
        example: 65.00,
        nullable: true
    )]
    #[Groups(['api'])]
    private ?string $cleaningFee = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    #[Assert\Positive]
    #[OA\Property(
        description: "Anzahl möglicher Aufbettungen (zusätzliche Schlafplätze) im Zimmer",
        type: "integer",
        example: 2,
        nullable: true
    )]
    #[Groups(['api'])]
    private ?int $extraBeds = null;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
    #[Assert\PositiveOrZero]
    #[OA\Property(
        description: "Basispreis pro Aufbettung pro Person und Nacht in Euro (Saisonzeiten können überschreiben)",
        type: "number",
        format: "float",
        example: 25.00,
        nullable: true
    )]
    #[Groups(['api'])]
    private ?string $extraBedPrice = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    #[Assert\Positive]
    #[OA\Property(
        description: "Allgemeiner Mindestaufenthalt in Nächten außerhalb von Saisonzeiten mit eigenem Mindestaufenthalt",
        type: "integer",
        example: 2,
        nullable: true
    )]
    #[Groups(['api'])]
    private ?int $defaultMinStayNights = null;

    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    #[OA\Property(
        description: "Etage / Lage der Ferienwohnung (z.B. '1. Obergeschoss')",
        type: "string",
        example: "1. Obergeschoss",
        nullable: true
    )]
    #[Groups(['api'])]
    private ?string $floor = null;

    #[ORM\Column(type: 'string', length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    #[OA\Property(
        description: "URL zum iCal-Feed von Booking.com für Kalendersynchronisation",
        example: "https://admin.booking.com/ical/feed.a1b2c3d4.ics",
        nullable: true
    )]
    private ?string $icalUrlBooking = null;

    #[ORM\Column(type: 'string', length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    #[OA\Property(
        description: "URL zum iCal-Feed von HomeAway für Kalendersynchronisation",
        example: "https://www.homeaway.com/ical/feed.x1y2z3.ics",
        nullable: true
    )]
    private ?string $icalUrlHomeaway = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    #[OA\Property(
        description: "Zeitpunkt der letzten Synchronisation mit Booking.com",
        type: "string",
        format: "date-time",
        nullable: true
    )]
    private ?\DateTimeInterface $lastSyncBooking = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    #[OA\Property(
        description: "Zeitpunkt der letzten Synchronisation mit HomeAway",
        type: "string",
        format: "date-time",
        nullable: true
    )]
    private ?\DateTimeInterface $lastSyncHomeaway = null;

    #[ORM\Column(type: 'string', length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    #[OA\Property(
        description: "URL zur privaten iCal-Adresse eines Google Kalenders",
        example: "https://calendar.google.com/calendar/ical/xxx/private-xxx/basic.ics",
        nullable: true
    )]
    private ?string $icalUrlGoogle = null;

    #[ORM\Column(type: 'string', length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    #[OA\Property(
        description: "HTTPS-Deep-Link zur Verfügbarkeitsseite der Wohnung im Booking.com-Extranet (für den Sperr-Assistenten)",
        example: "https://admin.booking.com/hotel/hoteladmin.html?hotel_id=1234567",
        nullable: true
    )]
    private ?string $bookingComExtranetUrl = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    #[OA\Property(
        description: "Zeitpunkt der letzten Synchronisation mit Google Kalender",
        type: "string",
        format: "date-time",
        nullable: true
    )]
    private ?\DateTimeInterface $lastSyncGoogle = null;

    #[ORM\Column(type: 'string', length: 1000, nullable: true)]
    #[OA\Property(description: "Fehlermeldung des letzten fehlgeschlagenen Booking.com-Syncs", nullable: true)]
    private ?string $lastSyncErrorBooking = null;

    #[ORM\Column(type: 'string', length: 1000, nullable: true)]
    #[OA\Property(description: "Fehlermeldung des letzten fehlgeschlagenen HomeAway-Syncs", nullable: true)]
    private ?string $lastSyncErrorHomeaway = null;

    #[ORM\Column(type: 'string', length: 1000, nullable: true)]
    #[OA\Property(description: "Fehlermeldung des letzten fehlgeschlagenen Google-Syncs", nullable: true)]
    private ?string $lastSyncErrorGoogle = null;

    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    #[OA\Property(
        description: "Optimistic Locking Counter - wird bei jedem Update erhöht",
        example: 1
    )]
    private int $version = 0;

    #[ORM\Column(type: 'boolean')]
    #[OA\Property(
        description: "Gibt an, ob das Zimmer aktiv ist und gebucht werden kann",
        example: true
    )]
    #[Groups(['api'])]
    private bool $isActive = true;

    #[ORM\Column(type: 'string', unique: true, length: 64)]
    private string $icalExportToken;

    #[ORM\OneToMany(mappedBy: 'room', targetEntity: SeasonPrice::class, orphanRemoval: true)]
    private Collection $seasonPrices;

    #[ORM\OneToMany(mappedBy: 'room', targetEntity: RoomService::class, orphanRemoval: true)]
    private Collection $roomServices;

    #[ORM\Column(type: 'datetime')]
    #[OA\Property(
        description: "Erstellungszeitpunkt des Datensatzes",
        type: "string",
        format: "date-time"
    )]
    private \DateTimeInterface $createdAt;

    #[ORM\Column(type: 'datetime')]
    #[OA\Property(
        description: "Zeitpunkt der letzten Aktualisierung des Datensatzes",
        type: "string",
        format: "date-time"
    )]
    private \DateTimeInterface $updatedAt;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
        $this->seasonPrices = new ArrayCollection();
        $this->roomServices = new ArrayCollection();
        $this->regenerateIcalExportToken();
    }

    public function getIcalExportToken(): string
    {
        return $this->icalExportToken;
    }

    public function regenerateIcalExportToken(): void
    {
        $this->icalExportToken = bin2hex(random_bytes(16));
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

    public function getSlug(): string
    {
        return $this->slug;
    }

    public function setSlug(string $slug): static
    {
        $this->slug = $slug;
        $this->updatedAt = new \DateTime();

        return $this;
    }
    #[ORM\PrePersist]
    #[ORM\PreUpdate]
    public function ensureSlug(): void
    {
        if (empty($this->slug)) {
            // Generiere einen Slug aus dem Namen, falls er null ist
            $this->slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $this->name)));
        }
    }
    public function getCapacity(): int
    {
        return $this->capacity;
    }

    public function setCapacity(int $capacity): static
    {
        $this->capacity = $capacity;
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

    public function getShortDescription(): ?string
    {
        return $this->shortDescription;
    }

    public function setShortDescription(?string $shortDescription): static
    {
        $this->shortDescription = $shortDescription;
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

    public function getAmenities(): ?array
    {
        return $this->amenities;
    }

    public function setAmenities(?array $amenities): static
    {
        $this->amenities = $amenities;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getFeatures(): ?array
    {
        return $this->features;
    }

    public function setFeatures(?array $features): static
    {
        $this->features = $features;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getImages(): ?array
    {
        return $this->images;
    }

    public function setImages(?array $images): static
    {
        $this->images = $images;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getSizeSqm(): ?int
    {
        return $this->sizeSqm;
    }

    public function setSizeSqm(?int $sizeSqm): static
    {
        $this->sizeSqm = $sizeSqm;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getCleaningFee(): ?string
    {
        return $this->cleaningFee;
    }

    public function setCleaningFee(?string $cleaningFee): static
    {
        $this->cleaningFee = $cleaningFee;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getExtraBeds(): ?int
    {
        return $this->extraBeds;
    }

    public function setExtraBeds(?int $extraBeds): static
    {
        $this->extraBeds = $extraBeds;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getExtraBedPrice(): ?string
    {
        return $this->extraBedPrice;
    }

    public function setExtraBedPrice(?string $extraBedPrice): static
    {
        $this->extraBedPrice = $extraBedPrice;
        $this->updatedAt = new \DateTime();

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
            $roomService->setRoom($this);
        }

        return $this;
    }

    public function removeRoomService(RoomService $roomService): static
    {
        $this->roomServices->removeElement($roomService);

        return $this;
    }

    public function getDefaultMinStayNights(): ?int
    {
        return $this->defaultMinStayNights;
    }

    public function setDefaultMinStayNights(?int $defaultMinStayNights): static
    {
        $this->defaultMinStayNights = $defaultMinStayNights;

        return $this;
    }

    public function getFloor(): ?string
    {
        return $this->floor;
    }

    public function setFloor(?string $floor): static
    {
        $this->floor = $floor;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getIcalUrlBooking(): ?string
    {
        return $this->icalUrlBooking;
    }

    public function setIcalUrlBooking(?string $icalUrlBooking): static
    {
        $this->icalUrlBooking = $icalUrlBooking;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getIcalUrlHomeaway(): ?string
    {
        return $this->icalUrlHomeaway;
    }

    public function setIcalUrlHomeaway(?string $icalUrlHomeaway): static
    {
        $this->icalUrlHomeaway = $icalUrlHomeaway;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getLastSyncBooking(): ?\DateTimeInterface
    {
        return $this->lastSyncBooking;
    }

    public function setLastSyncBooking(?\DateTimeInterface $lastSyncBooking): static
    {
        $this->lastSyncBooking = $lastSyncBooking;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getLastSyncHomeaway(): ?\DateTimeInterface
    {
        return $this->lastSyncHomeaway;
    }

    public function setLastSyncHomeaway(?\DateTimeInterface $lastSyncHomeaway): static
    {
        $this->lastSyncHomeaway = $lastSyncHomeaway;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getIcalUrlGoogle(): ?string
    {
        return $this->icalUrlGoogle;
    }

    public function setIcalUrlGoogle(?string $icalUrlGoogle): static
    {
        $this->icalUrlGoogle = $icalUrlGoogle;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getLastSyncGoogle(): ?\DateTimeInterface
    {
        return $this->lastSyncGoogle;
    }

    public function getBookingComExtranetUrl(): ?string
    {
        return $this->bookingComExtranetUrl;
    }

    public function setBookingComExtranetUrl(?string $bookingComExtranetUrl): static
    {
        $this->bookingComExtranetUrl = $bookingComExtranetUrl;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function setLastSyncGoogle(?\DateTimeInterface $lastSyncGoogle): static
    {
        $this->lastSyncGoogle = $lastSyncGoogle;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getLastSyncErrorBooking(): ?string
    {
        return $this->lastSyncErrorBooking;
    }

    public function setLastSyncErrorBooking(?string $lastSyncErrorBooking): static
    {
        $this->lastSyncErrorBooking = $lastSyncErrorBooking;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getLastSyncErrorHomeaway(): ?string
    {
        return $this->lastSyncErrorHomeaway;
    }

    public function setLastSyncErrorHomeaway(?string $lastSyncErrorHomeaway): static
    {
        $this->lastSyncErrorHomeaway = $lastSyncErrorHomeaway;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getLastSyncErrorGoogle(): ?string
    {
        return $this->lastSyncErrorGoogle;
    }

    public function setLastSyncErrorGoogle(?string $lastSyncErrorGoogle): static
    {
        $this->lastSyncErrorGoogle = $lastSyncErrorGoogle;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function setVersion(int $version): static
    {
        $this->version = $version;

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
}