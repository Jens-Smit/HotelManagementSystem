<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Room;
use App\Repository\RoomRepository;
use App\Service\AdminSerializer;
use App\Service\AuditLoggerService;
use App\Service\IcalUrlValidator;
use App\Service\ICalSyncService;
use App\Service\RoomImageService;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin')]
#[OA\Tag(name: 'Admin')]
class AdminRoomController extends AbstractController
{
    private const ALLOWED_ROOM_FIELDS = [
        'name', 'shortDescription', 'capacity', 'basePrice', 'cleaningFee', 'isActive',
        'description', 'amenities', 'features', 'sizeSqm', 'floor',
        'icalUrlBooking', 'icalUrlHomeaway', 'icalUrlGoogle', 'bookingComExtranetUrl', 'defaultMinStayNights',
        'extraBeds', 'extraBedPrice',
    ];

    public function __construct(
        private readonly RoomRepository $roomRepository,
        private readonly EntityManagerInterface $em,
        private readonly IcalUrlValidator $icalUrlValidator,
        private readonly RoomImageService $imageService,
        private readonly ICalSyncService $icalSyncService,
        private readonly AuditLoggerService $auditLogger,
        private readonly AdminSerializer $serializer,
        private readonly \App\Repository\ServiceRepository $serviceRepository,
        private readonly \App\Repository\RoomServiceRepository $roomServiceRepository,
    ) {}

    #[OA\Response(response: 200, description: 'Liste aller Zimmer inklusive inaktiver')]
    #[Route('/rooms', name: 'api_admin_rooms_list', methods: ['GET'])]
    public function listRooms(): JsonResponse
    {
        $rooms = $this->roomRepository->findAll();

        return $this->json(['data' => array_map(fn (Room $r) => $this->serializer->serializeRoom($r), $rooms)]);
    }


    #[OA\Response(response: 201, description: 'Neue Ferienwohnung angelegt')]
    #[OA\Response(response: 400, description: 'Ungültige Felder')]
    #[Route('/rooms', name: 'api_admin_room_create', methods: ['POST'])]
    public function createRoom(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->json([
                'success' => false,
                'error' => 'INVALID_BODY',
                'message' => 'Ungültiger Request-Body.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $errors = [];

        $name = $data['name'] ?? null;
        if (!\is_string($name) || '' === trim($name)) {
            $errors[] = 'Name darf nicht leer sein.';
        }
        $capacity = $data['capacity'] ?? null;
        if (!\is_int($capacity) || $capacity < 1 || $capacity > 20) {
            $errors[] = 'Kapazität muss zwischen 1 und 20 liegen.';
        }
        $basePrice = $data['basePrice'] ?? null;
        if (!\is_string($basePrice) || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $basePrice)) {
            $errors[] = 'Basispreis muss im Format 123.45 angegeben werden.';
        }

        if ($errors) {
            return $this->json([
                'success' => false,
                'error' => 'VALIDATION_ERROR',
                'errors' => $errors,
                'message' => implode(' ', $errors),
            ], Response::HTTP_BAD_REQUEST);
        }

        $slug = $this->generateSlug(\is_string($name) ? $name : '');
        if ($this->roomRepository->count(['slug' => $slug]) > 0) {
            return $this->json([
                'success' => false,
                'error' => 'SLUG_COLLISION',
                'message' => sprintf('Der automatisch erzeugte Slug "%s" ist bereits vergeben. Bitte einen anderen Namen wählen.', $slug),
            ], Response::HTTP_BAD_REQUEST);
        }

        $room = new Room();
        $room->setName(trim($name));
        $room->setSlug($slug);
        $room->setCapacity($capacity);
        $room->setBasePrice($basePrice);
        $room->setIsActive((bool) ($data['isActive'] ?? true));

        if (isset($data['cleaningFee'])) {
            if (!\is_string($data['cleaningFee']) || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $data['cleaningFee'])) {
                return $this->json([
                    'success' => false,
                    'error' => 'VALIDATION_ERROR',
                    'errors' => ['Endreinigungsgebühr muss im Format 123.45 angegeben werden.'],
                    'message' => 'Endreinigungsgebühr muss im Format 123.45 angegeben werden.',
                ], Response::HTTP_BAD_REQUEST);
            }
            $room->setCleaningFee($data['cleaningFee']);
        }

        $this->applyOptionalFields($room, $data, $errors);
        if ($errors) {
            return $this->json([
                'success' => false,
                'error' => 'VALIDATION_ERROR',
                'errors' => $errors,
                'message' => implode(' ', $errors),
            ], Response::HTTP_BAD_REQUEST);
        }

        $this->em->persist($room);
        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_ROOM_CREATED', [
            'room_id' => $room->getId()?->toRfc4122(),
            'name' => $room->getName(),
        ]);

        return $this->json(['success' => true, 'data' => $this->serializer->serializeRoom($room)], Response::HTTP_CREATED);
    }


    #[OA\Response(response: 200, description: 'Zimmer aktualisiert')]
    #[OA\Response(response: 400, description: 'Ungültige Felder')]
    #[OA\Response(response: 404, description: 'Zimmer nicht gefunden')]
    #[Route('/rooms/{id}', name: 'api_admin_room_update', methods: ['PATCH'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function updateRoom(string $id, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->json([
                'success' => false,
                'error' => 'INVALID_BODY',
                'message' => 'Ungültiger Request-Body.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $room = $this->roomRepository->find($id);
        if (!$room) {
            return $this->json([
                'success' => false,
                'error' => 'ROOM_NOT_FOUND',
                'message' => 'Zimmer nicht gefunden.',
            ], Response::HTTP_NOT_FOUND);
        }

        $errors = [];
        foreach ($data as $field => $value) {
            if (!\in_array($field, self::ALLOWED_ROOM_FIELDS, true)) {
                continue;
            }

            switch ($field) {
                case 'name':
                    if (!\is_string($value) || '' === trim($value)) {
                        $errors[] = 'Name darf nicht leer sein.';
                        break;
                    }
                    $room->setName(trim($value));
                    break;
                case 'shortDescription':
                    $room->setShortDescription(\is_string($value) ? trim($value) : $room->getShortDescription());
                    break;
                case 'capacity':
                    if (!\is_int($value) || $value < 1 || $value > 20) {
                        $errors[] = 'Kapazität muss zwischen 1 und 20 liegen.';
                        break;
                    }
                    $room->setCapacity($value);
                    break;
                case 'basePrice':
                    if (!\is_string($value) || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $value)) {
                        $errors[] = 'Preis muss im Format 123.45 angegeben werden.';
                        break;
                    }
                    $room->setBasePrice($value);
                    break;
                case 'cleaningFee':
                    if ($value === null || (\is_string($value) && '' === trim($value))) {
                        $room->setCleaningFee(null);
                        break;
                    }
                    if (!\is_string($value) || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', trim($value))) {
                        $errors[] = 'Preis muss im Format 123.45 angegeben werden.';
                        break;
                    }
                    $room->setCleaningFee(trim($value));
                    break;
                case 'isActive':
                    $room->setIsActive((bool) $value);
                    break;
                case 'icalUrlBooking':
                case 'icalUrlHomeaway':
                case 'icalUrlGoogle':
                    $error = $this->icalUrlValidator->validate(\is_string($value) ? $value : null);
                    if ($error !== null) {
                        $errors[] = sprintf('%s: %s', $field, $error);
                        break;
                    }
                    $room->{'set'.ucfirst($field)}(\is_string($value) && '' !== trim($value) ? trim($value) : null);
                    break;
                case 'bookingComExtranetUrl':
                    $error = $this->icalUrlValidator->validate(\is_string($value) ? $value : null);
                    if ($error !== null) {
                        $errors[] = sprintf('%s: %s', $field, $error);
                        break;
                    }
                    $room->setBookingComExtranetUrl(\is_string($value) && '' !== trim($value) ? trim($value) : null);
                    break;
                case 'sizeSqm':
                    if ($value !== null && (!\is_int($value) || $value < 1)) {
                        $errors[] = 'Wohnfläche muss eine positive ganze Zahl sein.';
                        break;
                    }
                    $room->setSizeSqm($value);
                    break;
                case 'defaultMinStayNights':
                    if ($value !== null && (!\is_int($value) || $value < 1)) {
                        $errors[] = 'Mindestaufenthalt muss eine positive ganze Zahl sein.';
                        break;
                    }
                    $room->setDefaultMinStayNights($value);
                    break;
                case 'extraBeds':
                    if ($value !== null && (!\is_int($value) || $value < 1 || $value > 10)) {
                        $errors[] = 'Anzahl Aufbettungen muss zwischen 1 und 10 liegen.';
                        break;
                    }
                    $room->setExtraBeds($value);
                    break;
                case 'extraBedPrice':
                    if ($value === null || (\is_string($value) && '' === trim($value))) {
                        $room->setExtraBedPrice(null);
                        break;
                    }
                    if (!\is_string($value) || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', trim($value))) {
                        $errors[] = 'Aufbettungspreis muss im Format 123.45 angegeben werden.';
                        break;
                    }
                    $room->setExtraBedPrice(trim($value));
                    break;
                case 'amenities':
                case 'features':
                    if ($value !== null && !\is_array($value)) {
                        $errors[] = sprintf('%s muss eine Liste von Zeichenketten sein.', $field);
                        break;
                    }
                    $room->{'set'.ucfirst($field)}(\is_array($value) ? array_values(array_filter($value, 'is_string')) : null);
                    break;
                default:
                    $room->{'set'.ucfirst($field)}(\is_string($value) ? $value : null);
                    break;
            }
        }

        if ($errors) {
            return $this->json([
                'success' => false,
                'error' => 'VALIDATION_ERROR',
                'errors' => $errors,
                'message' => implode(' ', $errors),
            ], Response::HTTP_BAD_REQUEST);
        }

        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_ROOM_UPDATED', [
            'room_id' => $room->getId()?->toRfc4122(),
            'fields' => array_keys($data),
        ]);

        return $this->json(['success' => true, 'data' => $this->serializer->serializeRoom($room)]);
    }


    #[OA\Response(response: 201, description: 'Bild hochgeladen')]
    #[Route('/rooms/{id}/images', name: 'api_admin_room_image_upload', methods: ['POST'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function uploadImage(string $id, Request $request): JsonResponse
    {
        $room = $this->roomRepository->find($id);
        if (!$room) {
            return $this->json(['success' => false, 'error' => 'ROOM_NOT_FOUND', 'message' => 'Zimmer nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $file = $request->files->get('image');
        if (!$file instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
            return $this->json(['success' => false, 'error' => 'MISSING_FILE', 'message' => 'Keine Datei im Feld "image" übermittelt.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $url = $this->imageService->upload($room, $file);
        } catch (\Symfony\Component\HttpKernel\Exception\BadRequestHttpException $e) {
            return $this->json(['success' => false, 'error' => 'INVALID_FILE', 'message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        } catch (\Exception $e) {
            return $this->json(['success' => false, 'error' => 'UPLOAD_FAILED', 'message' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        $images = $room->getImages() ?? [];
        $images[] = $url;
        $room->setImages($images);
        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_IMAGE_UPLOADED', [
            'room_id' => $room->getId()?->toRfc4122(),
            'url' => $url,
        ]);

        return $this->json(['success' => true, 'data' => ['url' => $url, 'images' => $room->getImages()]], Response::HTTP_CREATED);
    }


    #[OA\Response(response: 200, description: 'Bildreihenfolge aktualisiert')]
    #[Route('/rooms/{id}/images', name: 'api_admin_room_image_order', methods: ['PUT'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function reorderImages(string $id, Request $request): JsonResponse
    {
        $room = $this->roomRepository->find($id);
        if (!$room) {
            return $this->json(['success' => false, 'error' => 'ROOM_NOT_FOUND', 'message' => 'Zimmer nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        $urls = $data['images'] ?? null;
        if (!\is_array($urls)) {
            return $this->json(['success' => false, 'error' => 'INVALID_BODY', 'message' => 'Erwartet: {"images": ["url1", "url2", ...]}'], Response::HTTP_BAD_REQUEST);
        }

        $room->setImages($this->imageService->reorder($room, $urls));
        $this->em->flush();

        return $this->json(['success' => true, 'data' => ['images' => $room->getImages()]]);
    }


    #[OA\Response(response: 200, description: 'Bild gelöscht')]
    #[Route('/rooms/{id}/images', name: 'api_admin_room_image_delete', methods: ['DELETE'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function deleteImage(string $id, Request $request): JsonResponse
    {
        $room = $this->roomRepository->find($id);
        if (!$room) {
            return $this->json(['success' => false, 'error' => 'ROOM_NOT_FOUND', 'message' => 'Zimmer nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        $url = $data['url'] ?? null;
        if (!\is_string($url) || '' === $url) {
            return $this->json(['success' => false, 'error' => 'INVALID_BODY', 'message' => 'Erwartet: {"url": "..."}'], Response::HTTP_BAD_REQUEST);
        }

        $images = $room->getImages() ?? [];
        if (!\in_array($url, $images, true)) {
            return $this->json(['success' => false, 'error' => 'IMAGE_NOT_FOUND', 'message' => 'Bild ist der Wohnung nicht zugeordnet.'], Response::HTTP_NOT_FOUND);
        }

        $room->setImages(array_values(array_filter($images, fn (string $i) => $i !== $url)));
        $this->imageService->deleteByUrl($url);
        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_IMAGE_DELETED', [
            'room_id' => $room->getId()?->toRfc4122(),
            'url' => $url,
        ]);

        return $this->json(['success' => true, 'data' => ['images' => $room->getImages()]]);
    }


    #[OA\Response(response: 200, description: 'Kalender jetzt synchronisiert')]
    #[Route('/rooms/{id}/sync', name: 'api_admin_room_sync', methods: ['POST'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function syncRoom(string $id): JsonResponse
    {
        $room = $this->roomRepository->find($id);
        if (!$room) {
            return $this->json(['success' => false, 'error' => 'ROOM_NOT_FOUND', 'message' => 'Zimmer nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $newBookings = $this->icalSyncService->syncRoomCalendar($room);
        $this->em->flush();

        return $this->json([
            'success' => true,
            'data' => [
                'new_bookings' => \count($newBookings),
                'room' => $this->serializer->serializeRoom($room),
            ],
        ]);
    }


    #[OA\Response(response: 200, description: 'Neuen iCal-Export-Token erzeugt; alte Feed-URL ist damit ungültig')]
    #[OA\Response(response: 404, description: 'Zimmer nicht gefunden')]
    #[Route('/rooms/{id}/ical-token', name: 'api_admin_room_ical_token', methods: ['POST'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function rotateIcalExportToken(string $id): JsonResponse
    {
        $room = $this->roomRepository->find($id);
        if (!$room) {
            return $this->json(['success' => false, 'error' => 'ROOM_NOT_FOUND', 'message' => 'Zimmer nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $room->regenerateIcalExportToken();
        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_ROOM_ICAL_TOKEN_ROTATED', [
            'room_id' => $room->getId()?->toRfc4122(),
        ]);

        return $this->json(['success' => true, 'data' => $this->serializer->serializeRoom($room)]);
    }


    private function generateSlug(string $name): string
    {
        $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $name) ?? ''));
        return trim($slug, '-') ?: 'wohnung';
    }


    /**
     * @param array<string, mixed> $data
     * @param array<string> $errors
     */
    private function applyOptionalFields(Room $room, array $data, array &$errors): void
    {
        if (\array_key_exists('shortDescription', $data) && \is_string($data['shortDescription'])) {
            $room->setShortDescription($data['shortDescription']);
        }
        if (\array_key_exists('description', $data) && \is_string($data['description'])) {
            $room->setDescription($data['description']);
        }
        if (isset($data['amenities'])) {
            $room->setAmenities(\is_array($data['amenities']) ? array_values(array_filter($data['amenities'], 'is_string')) : null);
        }
        if (isset($data['features'])) {
            $room->setFeatures(\is_array($data['features']) ? array_values(array_filter($data['features'], 'is_string')) : null);
        }
        if (isset($data['sizeSqm'])) {
            if (!\is_int($data['sizeSqm']) || $data['sizeSqm'] < 1) {
                $errors[] = 'Wohnfläche muss eine positive ganze Zahl sein.';
            } else {
                $room->setSizeSqm($data['sizeSqm']);
            }
        }
        if (\array_key_exists('extraBeds', $data)) {
            if ($data['extraBeds'] !== null && (!\is_int($data['extraBeds']) || $data['extraBeds'] < 1 || $data['extraBeds'] > 10)) {
                $errors[] = 'Anzahl Aufbettungen muss zwischen 1 und 10 liegen.';
            } else {
                $room->setExtraBeds($data['extraBeds']);
            }
        }
        if (\array_key_exists('extraBedPrice', $data)) {
            if ($data['extraBedPrice'] === null || (\is_string($data['extraBedPrice']) && '' === trim($data['extraBedPrice']))) {
                $room->setExtraBedPrice(null);
            } elseif (!\is_string($data['extraBedPrice']) || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', trim($data['extraBedPrice']))) {
                $errors[] = 'Aufbettungspreis muss im Format 123.45 angegeben werden.';
            } else {
                $room->setExtraBedPrice(trim($data['extraBedPrice']));
            }
        }
        if (\array_key_exists('floor', $data) && \is_string($data['floor'])) {
            $room->setFloor($data['floor']);
        }
        foreach (['icalUrlBooking', 'icalUrlHomeaway', 'icalUrlGoogle'] as $field) {
            if (\array_key_exists($field, $data)) {
                $error = $this->icalUrlValidator->validate(\is_string($data[$field]) ? $data[$field] : null);
                if ($error !== null) {
                    $errors[] = sprintf('%s: %s', $field, $error);
                    continue;
                }
                $room->{'set'.ucfirst($field)}(\is_string($data[$field]) && '' !== trim($data[$field]) ? trim($data[$field]) : null);
            }
        }
    }


    #[OA\Response(response: 200, description: 'Dem Zimmer zugewiesene Services')]
    #[Route('/rooms/{id}/services', name: 'api_admin_room_services', methods: ['GET'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function listRoomServices(string $id): JsonResponse
    {
        $room = $this->roomRepository->find($id);
        if (!$room) {
            return $this->json(['success' => false, 'error' => 'ROOM_NOT_FOUND', 'message' => 'Zimmer nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        return $this->json(['data' => array_map(
            fn (\App\Entity\RoomService $rs) => $this->serializer->serializeService($rs->getService()),
            $this->roomServiceRepository->findForRoom($room)
        )]);
    }

    #[OA\Response(response: 201, description: 'Service dem Zimmer zugewiesen')]
    #[OA\Response(response: 400, description: 'Ungültiger Service oder bereits zugewiesen')]
    #[Route('/rooms/{id}/services', name: 'api_admin_room_service_assign', methods: ['POST'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function assignRoomService(string $id, Request $request): JsonResponse
    {
        $room = $this->roomRepository->find($id);
        if (!$room) {
            return $this->json(['success' => false, 'error' => 'ROOM_NOT_FOUND', 'message' => 'Zimmer nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        $service = \is_array($data) && isset($data['service_id'])
            ? $this->serviceRepository->find($data['service_id'])
            : null;
        if (!$service) {
            return $this->json(['success' => false, 'error' => 'SERVICE_NOT_FOUND', 'message' => 'Service nicht gefunden.'], Response::HTTP_BAD_REQUEST);
        }

        if ($this->roomServiceRepository->findOneBy(['room' => $room, 'service' => $service])) {
            return $this->json(['success' => false, 'error' => 'ALREADY_ASSIGNED', 'message' => 'Der Service ist diesem Zimmer bereits zugewiesen.'], Response::HTTP_BAD_REQUEST);
        }

        $assignment = new \App\Entity\RoomService();
        $assignment->setRoom($room);
        $assignment->setService($service);
        $this->em->persist($assignment);
        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_ROOM_SERVICE_ASSIGNED', [
            'room_id' => $room->getId()?->toRfc4122(),
            'service_id' => $service->getId()?->toRfc4122(),
        ]);

        return $this->json(['success' => true, 'data' => $this->serializer->serializeService($service)], Response::HTTP_CREATED);
    }

    #[OA\Response(response: 200, description: 'Service-Zuweisung entfernt')]
    #[Route('/rooms/{id}/services/{serviceId}', name: 'api_admin_room_service_unassign', methods: ['DELETE'], requirements: [
        'id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}',
        'serviceId' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}',
    ])]
    public function unassignRoomService(string $id, string $serviceId): JsonResponse
    {
        $room = $this->roomRepository->find($id);
        if (!$room) {
            return $this->json(['success' => false, 'error' => 'ROOM_NOT_FOUND', 'message' => 'Zimmer nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $service = $this->serviceRepository->find($serviceId);
        if (!$service) {
            return $this->json(['success' => false, 'error' => 'SERVICE_NOT_FOUND', 'message' => 'Service nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $assignment = $this->roomServiceRepository->findOneBy(['room' => $room, 'service' => $service]);
        if (!$assignment) {
            return $this->json(['success' => false, 'error' => 'NOT_ASSIGNED', 'message' => 'Der Service ist diesem Zimmer nicht zugewiesen.'], Response::HTTP_NOT_FOUND);
        }

        $this->em->remove($assignment);
        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_ROOM_SERVICE_UNASSIGNED', [
            'room_id' => $room->getId()?->toRfc4122(),
            'service_id' => $service->getId()?->toRfc4122(),
        ]);

        return $this->json(['success' => true]);
    }
}
