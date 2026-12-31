<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Room;
use App\Entity\SeasonPrice;
use App\Repository\RoomRepository;
use App\Repository\SeasonPriceRepository;
use App\Service\AdminSerializer;
use App\Service\AuditLoggerService;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin')]
#[OA\Tag(name: 'Admin')]
class AdminSeasonController extends AbstractController
{
    public function __construct(
        private readonly RoomRepository $roomRepository,
        private readonly SeasonPriceRepository $seasonPriceRepository,
        private readonly EntityManagerInterface $em,
        private readonly AuditLoggerService $auditLogger,
        private readonly AdminSerializer $serializer,
    ) {}

    #[OA\Response(response: 200, description: 'Saisonzeiten der Wohnung')]
    #[Route('/rooms/{id}/seasons', name: 'api_admin_room_seasons', methods: ['GET'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function listSeasons(string $id): JsonResponse
    {
        $room = $this->roomRepository->find($id);
        if (!$room) {
            return $this->json(['success' => false, 'error' => 'ROOM_NOT_FOUND', 'message' => 'Zimmer nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        return $this->json(['data' => array_map(fn (SeasonPrice $s) => $this->serializer->serializeSeason($s), $this->seasonPriceRepository->findOrderedByDate($room))]);
    }


    #[OA\Response(response: 201, description: 'Saisonzeit angelegt')]
    #[OA\Response(response: 400, description: 'Ungültige oder überlappende Saisonzeit')]
    #[Route('/rooms/{id}/seasons', name: 'api_admin_room_seasons_create', methods: ['POST'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function createSeason(string $id, Request $request): JsonResponse
    {
        $room = $this->roomRepository->find($id);
        if (!$room) {
            return $this->json(['success' => false, 'error' => 'ROOM_NOT_FOUND', 'message' => 'Zimmer nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        [$season, $errors] = $this->buildSeasonFromRequest($room, $request);
        if ($errors) {
            return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'errors' => $errors, 'message' => implode(' ', $errors)], Response::HTTP_BAD_REQUEST);
        }

        if ($this->seasonPriceRepository->findOverlapping($room, $season->getStartDate(), $season->getEndDate())) {
            return $this->json(['success' => false, 'error' => 'SEASON_OVERLAP', 'message' => 'Der Zeitraum überschneidet sich mit einer bestehenden Saisonzeit.'], Response::HTTP_BAD_REQUEST);
        }

        $this->em->persist($season);
        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_SEASON_CREATED', [
            'room_id' => $room->getId()?->toRfc4122(),
            'season_id' => $season->getId()?->toRfc4122(),
        ]);

        return $this->json(['success' => true, 'data' => $this->serializer->serializeSeason($season)], Response::HTTP_CREATED);
    }


    #[OA\Response(response: 200, description: 'Saisonzeit aktualisiert')]
    #[Route('/seasons/{id}', name: 'api_admin_season_update', methods: ['PATCH'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function updateSeason(string $id, Request $request): JsonResponse
    {
        /** @var SeasonPrice|null $season */
        $season = $this->seasonPriceRepository->find($id);
        if (!$season) {
            return $this->json(['success' => false, 'error' => 'SEASON_NOT_FOUND', 'message' => 'Saisonzeit nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->json(['success' => false, 'error' => 'INVALID_BODY', 'message' => 'Ungültiger Request-Body.'], Response::HTTP_BAD_REQUEST);
        }

        if (isset($data['name'])) {
            if (!\is_string($data['name']) || '' === trim($data['name'])) {
                return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Name der Saison darf nicht leer sein.'], Response::HTTP_BAD_REQUEST);
            }
            $season->setName(trim($data['name']));
        }
        if (isset($data['pricePerNight'])) {
            if (!\is_string($data['pricePerNight']) || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $data['pricePerNight'])) {
                return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Preis pro Nacht muss im Format 123.45 angegeben werden.'], Response::HTTP_BAD_REQUEST);
            }
            $season->setPricePerNight($data['pricePerNight']);
        }
        if (\array_key_exists('cleaningFee', $data)) {
            if ($data['cleaningFee'] !== null && (!\is_string($data['cleaningFee']) || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $data['cleaningFee']))) {
                return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Endreinigungsgebühr muss im Format 123.45 angegeben werden.'], Response::HTTP_BAD_REQUEST);
            }
            $season->setCleaningFee($data['cleaningFee']);
        }
        if (\array_key_exists('extraBedPrice', $data)) {
            if ($data['extraBedPrice'] !== null && (!\is_string($data['extraBedPrice']) || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $data['extraBedPrice']))) {
                return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Aufbettungspreis muss im Format 123.45 angegeben werden.'], Response::HTTP_BAD_REQUEST);
            }
            $season->setExtraBedPrice($data['extraBedPrice']);
        }
        if (\array_key_exists('minStayNights', $data)) {
            if ($data['minStayNights'] !== null && (!\is_int($data['minStayNights']) || $data['minStayNights'] < 1)) {
                return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Mindestaufenthalt muss eine positive ganze Zahl sein.'], Response::HTTP_BAD_REQUEST);
            }
            $season->setMinStayNights($data['minStayNights']);
        }

        $datesChanged = false;
        foreach (['startDate' => 'setStartDate', 'endDate' => 'setEndDate'] as $key => $setter) {
            if (isset($data[$key])) {
                $date = $this->parseDate($data[$key]);
                if ($date === null) {
                    return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Ungültiges Datum (Format Y-m-d erwartet).'], Response::HTTP_BAD_REQUEST);
                }
                $season->{$setter}($date);
                $datesChanged = true;
            }
        }

        if ($season->getEndDate() <= $season->getStartDate()) {
            return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Das Enddatum muss nach dem Startdatum liegen.'], Response::HTTP_BAD_REQUEST);
        }

        if ($datesChanged && $this->seasonPriceRepository->findOverlapping($season->getRoom(), $season->getStartDate(), $season->getEndDate(), $season)) {
            return $this->json(['success' => false, 'error' => 'SEASON_OVERLAP', 'message' => 'Der Zeitraum überschneidet sich mit einer bestehenden Saisonzeit.'], Response::HTTP_BAD_REQUEST);
        }

        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_SEASON_UPDATED', ['season_id' => $season->getId()?->toRfc4122()]);

        return $this->json(['success' => true, 'data' => $this->serializer->serializeSeason($season)]);
    }


    #[OA\Response(response: 200, description: 'Saisonzeit gelöscht')]
    #[Route('/seasons/{id}', name: 'api_admin_season_delete', methods: ['DELETE'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function deleteSeason(string $id): JsonResponse
    {
        /** @var SeasonPrice|null $season */
        $season = $this->seasonPriceRepository->find($id);
        if (!$season) {
            return $this->json(['success' => false, 'error' => 'SEASON_NOT_FOUND', 'message' => 'Saisonzeit nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $this->em->remove($season);
        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_SEASON_DELETED', ['season_id' => $id]);

        return $this->json(['success' => true]);
    }


    /**
     * @return array{0: SeasonPrice, 1: array<string>}
     */
    private function buildSeasonFromRequest(Room $room, Request $request): array
    {
        $data = json_decode($request->getContent(), true);
        $errors = [];
        if (!\is_array($data)) {
            return [new SeasonPrice(), ['Ungültiger Request-Body.']];
        }

        $name = $data['name'] ?? null;
        if (!\is_string($name) || '' === trim($name)) {
            $errors[] = 'Name der Saison darf nicht leer sein.';
        }

        $startDate = $this->parseDate($data['startDate'] ?? null);
        $endDate = $this->parseDate($data['endDate'] ?? null);
        if ($startDate === null || $endDate === null) {
            $errors[] = 'Start- und Enddatum werden im Format Y-m-d erwartet.';
        } elseif ($endDate <= $startDate) {
            $errors[] = 'Das Enddatum muss nach dem Startdatum liegen.';
        }

        $price = $data['pricePerNight'] ?? null;
        if (!\is_string($price) || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $price) || (float) $price <= 0) {
            $errors[] = 'Preis pro Nacht muss im Format 123.45 angegeben werden und größer als 0 sein.';
        }

        $cleaningFee = $data['cleaningFee'] ?? null;
        if ($cleaningFee !== null && (!\is_string($cleaningFee) || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $cleaningFee))) {
            $errors[] = 'Endreinigungsgebühr muss im Format 123.45 angegeben werden.';
        }

        $extraBedPrice = $data['extraBedPrice'] ?? null;
        if ($extraBedPrice !== null && (!\is_string($extraBedPrice) || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $extraBedPrice))) {
            $errors[] = 'Aufbettungspreis muss im Format 123.45 angegeben werden.';
        }

        $minStayNights = $data['minStayNights'] ?? null;
        if ($minStayNights !== null && (!\is_int($minStayNights) || $minStayNights < 1)) {
            $errors[] = 'Mindestaufenthalt muss eine positive ganze Zahl sein.';
        }

        if ($errors) {
            return [new SeasonPrice(), $errors];
        }

        $season = new SeasonPrice();
        $season->setRoom($room);
        $season->setName(trim($name));
        $season->setStartDate($startDate);
        $season->setEndDate($endDate);
        $season->setPricePerNight($price);
        $season->setCleaningFee(\is_string($cleaningFee) ? $cleaningFee : null);
        $season->setExtraBedPrice(\is_string($extraBedPrice) ? $extraBedPrice : null);
        $season->setMinStayNights(\is_int($minStayNights) ? $minStayNights : null);

        return [$season, []];
    }

    private function parseDate(mixed $value): ?\DateTime
    {
        if (!\is_string($value)) {
            return null;
        }
        $date = \DateTime::createFromFormat('Y-m-d', $value);
        if ($date === false) {
            return null;
        }

        return $date->setTime(0, 0);
    }


}
