<?php

namespace App\Entity;

use App\Repository\RoomServiceRepository;
use Doctrine\ORM\Mapping as ORM;
use OpenApi\Attributes as OA;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: RoomServiceRepository::class)]
#[ORM\Table(name: 'room_services')]
#[ORM\UniqueConstraint(name: 'unique_room_service', columns: ['room_id', 'service_id'])]
#[OA\Schema(
    description: "Zuweisung eines globalen Services zu einer Ferienwohnung",
    required: ['room', 'service']
)]
class RoomService
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'doctrine.uuid_generator')]
    #[OA\Property(description: "Eindeutige UUID der Zuweisung", type: "string", format: "uuid")]
    private ?Uuid $id = null;

    #[ORM\ManyToOne(targetEntity: Room::class, inversedBy: 'roomServices')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotBlank]
    private Room $room;

    #[ORM\ManyToOne(targetEntity: Service::class, inversedBy: 'roomServices')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotBlank]
    private Service $service;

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

    public function getService(): Service
    {
        return $this->service;
    }

    public function setService(Service $service): static
    {
        $this->service = $service;

        return $this;
    }
}
