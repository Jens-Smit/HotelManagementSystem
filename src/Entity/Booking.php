<?php

namespace App\Entity;

use App\Enum\BookingStatus;
use App\Repository\BookingRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: BookingRepository::class)]
#[ORM\Table(name: 'bookings')]
#[ORM\Index(name: 'idx_booking_hash', columns: ['booking_hash'])]
#[ORM\Index(columns: ['room_id', 'start_date', 'end_date'], name: 'idx_booking_dates')]
#[OA\Schema(
    description: "Repräsentiert eine Hotelbuchung mit allen relevanten Informationen",
    required: ['room', 'startDate', 'endDate', 'guestName', 'guestEmail', 'totalPrice', 'source', 'status']
)]
class Booking
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[OA\Property(
        description: "Eindeutige UUID der Buchung",
        type: "string",
        format: "uuid",
        example: "e5f6g7h8-i9j0-k1l2-m3n4-o5p6q7r8s9t0"
    )]
    #[Groups(['api'])]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(targetEntity: Room::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotBlank]
    #[OA\Property(
        description: "Referenz zum gebuchten Hotelzimmer",
        ref: new Model(type: Room::class, groups: ["api"])
    )]
    #[Groups(['api'])]
    private Room $room;

    #[ORM\Column(type: 'date')]
    #[Assert\NotBlank]
    #[OA\Property(
        description: "Check-In Datum der Buchung",
        type: "string",
        format: "date",
        example: "2026-03-15"
    )]
    #[Groups(['api'])]
    private \DateTimeInterface $startDate;

    #[ORM\Column(type: 'date')]
    #[Assert\NotBlank]
    #[Assert\GreaterThan(propertyPath: 'startDate')]
    #[OA\Property(
        description: "Check-Out Datum der Buchung",
        type: "string",
        format: "date",
        example: "2026-03-20"
    )]
    #[Groups(['api'])]
    private \DateTimeInterface $endDate;

    #[ORM\Column(type: 'string', length: 200)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 200)]
    #[OA\Property(
        description: "Name des Gastes",
        example: "Max Mustermann"
    )]
    #[Groups(['api'])]
    private string $guestName;

    #[ORM\Column(type: 'string', length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    #[Assert\Length(max: 180)]
    #[OA\Property(
        description: "E-Mail-Adresse des Gastes",
        example: "max.mustermann@example.com"
    )]
    #[Groups(['api'])]
    private string $guestEmail;

    #[ORM\Column(type: 'string', length: 50, nullable: true)]
    #[Assert\Length(max: 50)]
    #[OA\Property(
        description: "Telefonnummer des Gastes",
        example: "+49 123 456789",
        nullable: true
    )]
    #[Groups(['api'])]
    private ?string $guestPhone = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    #[Assert\Range(min: 1, max: 20)]
    #[OA\Property(
        description: "Personenzahl der Buchung",
        type: "integer",
        example: 2,
        nullable: true
    )]
    #[Groups(['api'])]
    private ?int $guestCount = null;

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2)]
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero]
    #[OA\Property(
        description: "Gesamtpreis der Buchung in Euro",
        type: "number",
        format: "float",
        example: 600.00
    )]
    #[Groups(['api'])]
    private string $totalPrice;

    #[ORM\Column(type: 'string', length: 20)]
    #[Assert\NotBlank]
    #[Assert\Choice(choices: ['website', 'booking_com', 'homeaway', 'google', 'manual'])]
    #[OA\Property(
        description: "Quelle der Buchung",
        enum: ['website', 'booking_com', 'homeaway', 'google', 'manual'],
        example: "website"
    )]
    #[Groups(['api'])]
    private string $source;

    #[ORM\Column(type: 'string', length: 20)]
    #[Assert\NotBlank]
    #[OA\Property(
        description: "Status der Buchung",
        enum: ['pending', 'confirmed', 'wait_for_pay', 'cancelled', 'blocked'],
        example: "confirmed"
    )]
    #[Groups(['api'])]
    private string $status;

    #[ORM\Column(type: 'string', length: 20, options: ['default' => 'none'])]
    #[OA\Property(
        description: "Zahlungsstatus der Buchung",
        enum: ['none', 'wait_for_pay', 'deposit_paid', 'fully_paid'],
        example: "none"
    )]
    #[Groups(['api'])]
    private string $paymentStatus = 'none';

    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
    #[OA\Property(
        description: "Fälliger Anzahlungsbetrag in Euro",
        type: "number",
        format: "float",
        example: 180.00,
        nullable: true
    )]
    #[Groups(['api'])]
    private ?string $depositAmount = null;

    #[ORM\Column(type: 'date', nullable: true)]
    #[OA\Property(
        description: "Frist, bis zu der die Anzahlung eingegangen sein muss",
        type: "string",
        format: "date",
        example: "2026-03-22",
        nullable: true
    )]
    #[Groups(['api'])]
    private ?\DateTimeInterface $depositDueDate = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $depositPaidAt = null;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTimeInterface $depositReminderSentAt = null;

    #[ORM\Column(type: 'date', nullable: true)]
    private ?\DateTimeInterface $depositCancelDate = null;

    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    #[Assert\Length(max: 100)]
    #[OA\Property(
        description: "Externe ID von Buchungsplattformen (z.B. Booking.com Referenz)",
        example: "BKG-12345678",
        nullable: true
    )]
    #[Groups(['api'])]
    private ?string $externalId = null;

    #[ORM\Column(type: 'text', nullable: true)]
    #[OA\Property(
        description: "Zusätzliche Notizen zur Buchung",
        example: "Frühstück inklusive, Allergikerzimmer",
        nullable: true
    )]
    #[Groups(['api'])]
    private ?string $notes = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    #[Assert\PositiveOrZero]
    #[OA\Property(
        description: "Anzahl gebuchter Aufbettungen (zusätzlicher Schlafplätze)",
        type: "integer",
        example: 1,
        nullable: true
    )]
    #[Groups(['api'])]
    private ?int $extraBeds = null;

    #[ORM\OneToMany(mappedBy: 'booking', targetEntity: BookingService::class, orphanRemoval: true, cascade: ['persist'])]
    private Collection $bookingServices;

    #[ORM\Column(type: 'string', length: 64, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 64)]
    #[OA\Property(
        description: "Eindeutiger Hash zur Identifikation der Buchung (für öffentliche Links)",
        example: "a1b2c3d4e5f6g7h8i9j0k1l2m3n4o5p6q7r8s9t0"
    )]
    #[Groups(['api'])]
    private string $bookingHash;

    #[ORM\Version]
    #[ORM\Column(type: 'integer')]
    #[OA\Property(
        description: "Optimistic Locking Counter - wird bei jedem Update erhöht",
        example: 1
    )]
    #[Groups(['api'])]
    private int $version = 0;

    #[ORM\Column(type: 'datetime')]
    #[OA\Property(
        description: "Erstellungszeitpunkt der Buchung",
        type: "string",
        format: "date-time"
    )]
    #[Groups(['api'])]
    private \DateTimeInterface $createdAt;

    #[ORM\Column(type: 'datetime')]
    #[OA\Property(
        description: "Zeitpunkt der letzten Aktualisierung der Buchung",
        type: "string",
        format: "date-time"
    )]
    #[Groups(['api'])]
    private \DateTimeInterface $updatedAt;

    public function __construct()
    {
        $this->createdAt = new \DateTime();
        $this->updatedAt = new \DateTime();
        $this->status = BookingStatus::PENDING->value;
        $this->bookingServices = new ArrayCollection();
    }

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
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getStartDate(): \DateTimeInterface
    {
        return $this->startDate;
    }

    public function setStartDate(\DateTimeInterface $startDate): static
    {
        $this->startDate = $startDate;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getEndDate(): \DateTimeInterface
    {
        return $this->endDate;
    }

    public function setEndDate(\DateTimeInterface $endDate): static
    {
        $this->endDate = $endDate;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getGuestName(): string
    {
        return $this->guestName;
    }

    public function setGuestName(string $guestName): static
    {
        $this->guestName = $guestName;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getGuestEmail(): string
    {
        return $this->guestEmail;
    }

    public function setGuestEmail(string $guestEmail): static
    {
        $this->guestEmail = $guestEmail;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getGuestPhone(): ?string
    {
        return $this->guestPhone;
    }

    public function setGuestPhone(?string $guestPhone): static
    {
        $this->guestPhone = $guestPhone;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getGuestCount(): ?int
    {
        return $this->guestCount;
    }

    public function setGuestCount(?int $guestCount): static
    {
        $this->guestCount = $guestCount;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getTotalPrice(): string
    {
        return $this->totalPrice;
    }

    public function setTotalPrice(string $totalPrice): static
    {
        $this->totalPrice = $totalPrice;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function setSource(string $source): static
    {
        $this->source = $source;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): static
    {
        $this->status = $status;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getPaymentStatus(): string
    {
        return $this->paymentStatus;
    }

    public function setPaymentStatus(string $paymentStatus): static
    {
        $this->paymentStatus = $paymentStatus;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getDepositAmount(): ?string
    {
        return $this->depositAmount;
    }

    public function setDepositAmount(?string $depositAmount): static
    {
        $this->depositAmount = $depositAmount;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getDepositDueDate(): ?\DateTimeInterface
    {
        return $this->depositDueDate;
    }

    public function setDepositDueDate(?\DateTimeInterface $depositDueDate): static
    {
        $this->depositDueDate = $depositDueDate;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getDepositPaidAt(): ?\DateTimeInterface
    {
        return $this->depositPaidAt;
    }

    public function setDepositPaidAt(?\DateTimeInterface $depositPaidAt): static
    {
        $this->depositPaidAt = $depositPaidAt;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getDepositReminderSentAt(): ?\DateTimeInterface
    {
        return $this->depositReminderSentAt;
    }

    public function setDepositReminderSentAt(?\DateTimeInterface $depositReminderSentAt): static
    {
        $this->depositReminderSentAt = $depositReminderSentAt;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getDepositCancelDate(): ?\DateTimeInterface
    {
        return $this->depositCancelDate;
    }

    public function setDepositCancelDate(?\DateTimeInterface $depositCancelDate): static
    {
        $this->depositCancelDate = $depositCancelDate;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function setExternalId(?string $externalId): static
    {
        $this->externalId = $externalId;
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

        return $this;
    }

    /** @return Collection<int, BookingService> */
    public function getBookingServices(): Collection
    {
        return $this->bookingServices;
    }

    public function addBookingService(BookingService $bookingService): static
    {
        if (!$this->bookingServices->contains($bookingService)) {
            $this->bookingServices->add($bookingService);
            $bookingService->setBooking($this);
        }

        return $this;
    }

    public function removeBookingService(BookingService $bookingService): static
    {
        $this->bookingServices->removeElement($bookingService);

        return $this;
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): static
    {
        $this->notes = $notes;
        $this->updatedAt = new \DateTime();

        return $this;
    }

    public function getBookingHash(): string
    {
        return $this->bookingHash;
    }

    public function setBookingHash(string $bookingHash): static
    {
        $this->bookingHash = $bookingHash;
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