<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\SeasonPrice;
use App\Entity\Service;
use App\Entity\ServiceSeasonPrice;
use App\Enum\ServicePricingType;
use App\Repository\RoomServiceRepository;
use App\Repository\SeasonPriceRepository;
use App\Repository\ServiceRepository;
use App\Repository\ServiceSeasonPriceRepository;
use App\Service\AdminSerializer;
use App\Service\AuditLoggerService;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin/services')]
#[OA\Tag(name: 'Admin')]
class AdminServiceController extends AbstractController
{
    public function __construct(
        private readonly ServiceRepository $serviceRepository,
        private readonly ServiceSeasonPriceRepository $serviceSeasonPriceRepository,
        private readonly SeasonPriceRepository $seasonPriceRepository,
        private readonly RoomServiceRepository $roomServiceRepository,
        private readonly EntityManagerInterface $em,
        private readonly AuditLoggerService $auditLogger,
        private readonly AdminSerializer $serializer,
    ) {}

    #[OA\Response(response: 200, description: 'Liste aller Services')]
    #[Route('', name: 'api_admin_services_list', methods: ['GET'])]
    public function listServices(): JsonResponse
    {
        $data = array_map(
            fn (Service $s) => $this->serializer->serializeService($s, \count($this->roomServiceRepository->findBy(['service' => $s]))),
            $this->serviceRepository->findAllOrderedByName()
        );

        return $this->json(['data' => $data]);
    }

    #[OA\Response(response: 201, description: 'Service angelegt')]
    #[OA\Response(response: 400, description: 'Ungültige Felder')]
    #[Route('', name: 'api_admin_services_create', methods: ['POST'])]
    public function createService(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->json(['success' => false, 'error' => 'INVALID_BODY', 'message' => 'Ungültiger Request-Body.'], Response::HTTP_BAD_REQUEST);
        }

        $errors = [];

        $name = $data['name'] ?? null;
        if (!\is_string($name) || '' === trim($name)) {
            $errors[] = 'Name des Services darf nicht leer sein.';
        }

        $pricingType = null;
        if (\is_string($data['pricingType'] ?? null)) {
            $pricingType = ServicePricingType::tryFrom($data['pricingType']);
        }
        if ($pricingType === null) {
            $errors[] = sprintf(
                'Preislogik muss einer der Werte %s sein.',
                implode(', ', array_map(fn (ServicePricingType $t) => $t->value, ServicePricingType::cases()))
            );
        }

        $basePrice = $data['basePrice'] ?? null;
        if (!\is_string($basePrice) || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $basePrice)) {
            $errors[] = 'Basispreis muss im Format 123.45 angegeben werden.';
        }

        if ($errors) {
            return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'errors' => $errors, 'message' => implode(' ', $errors)], Response::HTTP_BAD_REQUEST);
        }

        $service = new Service();
        $service->setName(trim($name));
        $service->setPricingType($pricingType);
        $service->setBasePrice($basePrice);
        $service->setIsRequired((bool) ($data['isRequired'] ?? false));
        $service->setIsActive((bool) ($data['isActive'] ?? true));
        $this->applyDescription($service, $data);

        $this->em->persist($service);
        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_SERVICE_CREATED', [
            'service_id' => $service->getId()?->toRfc4122(),
            'name' => $service->getName(),
        ]);

        return $this->json(['success' => true, 'data' => $this->serializer->serializeService($service, 0)], Response::HTTP_CREATED);
    }

    #[OA\Response(response: 200, description: 'Service aktualisiert')]
    #[OA\Response(response: 400, description: 'Ungültige Felder')]
    #[OA\Response(response: 404, description: 'Service nicht gefunden')]
    #[Route('/{id}', name: 'api_admin_service_update', methods: ['PATCH'], priority: 2, requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function updateService(string $id, Request $request): JsonResponse
    {
        /** @var Service|null $service */
        $service = $this->serviceRepository->find($id);
        if (!$service) {
            return $this->json(['success' => false, 'error' => 'SERVICE_NOT_FOUND', 'message' => 'Service nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->json(['success' => false, 'error' => 'INVALID_BODY', 'message' => 'Ungültiger Request-Body.'], Response::HTTP_BAD_REQUEST);
        }

        if (\array_key_exists('name', $data)) {
            if (!\is_string($data['name']) || '' === trim($data['name'])) {
                return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Name des Services darf nicht leer sein.'], Response::HTTP_BAD_REQUEST);
            }
            $service->setName(trim($data['name']));
        }

        if (isset($data['pricingType'])) {
            $pricingType = \is_string($data['pricingType']) ? ServicePricingType::tryFrom($data['pricingType']) : null;
            if ($pricingType === null) {
                return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Unbekannte Preislogik.'], Response::HTTP_BAD_REQUEST);
            }
            $service->setPricingType($pricingType);
        }

        if (isset($data['basePrice'])) {
            if (!\is_string($data['basePrice']) || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $data['basePrice'])) {
                return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Basispreis muss im Format 123.45 angegeben werden.'], Response::HTTP_BAD_REQUEST);
            }
            $service->setBasePrice($data['basePrice']);
        }

        if (\array_key_exists('isRequired', $data)) {
            $service->setIsRequired((bool) $data['isRequired']);
        }

        if (\array_key_exists('isActive', $data)) {
            $service->setIsActive((bool) $data['isActive']);
        }

        $this->applyDescription($service, $data);

        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_SERVICE_UPDATED', ['service_id' => $service->getId()?->toRfc4122()]);

        return $this->json(['success' => true, 'data' => $this->serializer->serializeService($service)]);
    }

    #[OA\Response(response: 200, description: 'Service gelöscht')]
    #[OA\Response(response: 404, description: 'Service nicht gefunden')]
    #[Route('/{id}', name: 'api_admin_service_delete', methods: ['DELETE'], priority: 2, requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function deleteService(string $id): JsonResponse
    {
        /** @var Service|null $service */
        $service = $this->serviceRepository->find($id);
        if (!$service) {
            return $this->json(['success' => false, 'error' => 'SERVICE_NOT_FOUND', 'message' => 'Service nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $this->em->remove($service);
        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_SERVICE_DELETED', ['service_id' => $id]);

        return $this->json(['success' => true]);
    }

    #[OA\Response(response: 200, description: 'Saison-Preis-Overrides des Services')]
    #[Route('/{id}/overrides', name: 'api_admin_service_overrides', methods: ['GET'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function listOverrides(string $id): JsonResponse
    {
        /** @var Service|null $service */
        $service = $this->serviceRepository->find($id);
        if (!$service) {
            return $this->json(['success' => false, 'error' => 'SERVICE_NOT_FOUND', 'message' => 'Service nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        return $this->json(['data' => array_map(
            fn (ServiceSeasonPrice $o) => $this->serializer->serializeServiceOverride($o),
            $this->serviceSeasonPriceRepository->findForService($service)
        )]);
    }

    #[OA\Response(response: 200, description: 'Saison-Preis-Override gesetzt')]
    #[OA\Response(response: 400, description: 'Ungültige Saison oder Preis')]
    #[OA\Response(response: 404, description: 'Service oder Saison nicht gefunden')]
    #[Route('/{id}/overrides/{seasonId}', name: 'api_admin_service_override_set', methods: ['PUT'], requirements: [
        'id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}',
        'seasonId' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}',
    ])]
    public function setOverride(string $id, string $seasonId, Request $request): JsonResponse
    {
        /** @var Service|null $service */
        $service = $this->serviceRepository->find($id);
        if (!$service) {
            return $this->json(['success' => false, 'error' => 'SERVICE_NOT_FOUND', 'message' => 'Service nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        /** @var SeasonPrice|null $season */
        $season = $this->seasonPriceRepository->find($seasonId);
        if (!$season) {
            return $this->json(['success' => false, 'error' => 'SEASON_NOT_FOUND', 'message' => 'Saisonzeit nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        $price = $data['price'] ?? null;
        if (!\is_string($price) || !preg_match('/^\d{1,6}(\.\d{1,2})?$/', $price)) {
            return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Preis muss im Format 123.45 angegeben werden.'], Response::HTTP_BAD_REQUEST);
        }

        /** @var ServiceSeasonPrice|null $override */
        $override = $this->serviceSeasonPriceRepository->findOneBy(['service' => $service, 'seasonPrice' => $season]);
        if ($override === null) {
            $override = new ServiceSeasonPrice();
            $override->setService($service);
            $override->setSeasonPrice($season);
            $this->em->persist($override);
        }
        $override->setPrice($price);

        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_SERVICE_OVERRIDE_SET', [
            'service_id' => $service->getId()?->toRfc4122(),
            'season_id' => $season->getId()?->toRfc4122(),
        ]);

        return $this->json(['success' => true, 'data' => $this->serializer->serializeServiceOverride($override)]);
    }

    #[OA\Response(response: 200, description: 'Saison-Preis-Override gelöscht')]
    #[OA\Response(response: 404, description: 'Override nicht gefunden')]
    #[Route('/{id}/overrides/{seasonId}', name: 'api_admin_service_override_delete', methods: ['DELETE'], requirements: [
        'id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}',
        'seasonId' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}',
    ])]
    public function deleteOverride(string $id, string $seasonId): JsonResponse
    {
        /** @var Service|null $service */
        $service = $this->serviceRepository->find($id);
        if (!$service) {
            return $this->json(['success' => false, 'error' => 'SERVICE_NOT_FOUND', 'message' => 'Service nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        /** @var SeasonPrice|null $season */
        $season = $this->seasonPriceRepository->find($seasonId);
        if (!$season) {
            return $this->json(['success' => false, 'error' => 'SEASON_NOT_FOUND', 'message' => 'Saisonzeit nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        /** @var ServiceSeasonPrice|null $override */
        $override = $this->serviceSeasonPriceRepository->findOneBy(['service' => $service, 'seasonPrice' => $season]);
        if ($override === null) {
            return $this->json(['success' => false, 'error' => 'OVERRIDE_NOT_FOUND', 'message' => 'Für diese Saison ist kein Preis-Override hinterlegt.'], Response::HTTP_NOT_FOUND);
        }

        $this->em->remove($override);
        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_SERVICE_OVERRIDE_DELETED', [
            'service_id' => $service->getId()?->toRfc4122(),
            'season_id' => $season->getId()?->toRfc4122(),
        ]);

        return $this->json(['success' => true]);
    }

    private function applyDescription(Service $service, array $data): void
    {
        if (\array_key_exists('description', $data)) {
            $service->setDescription(\is_string($data['description']) && '' !== trim($data['description']) ? trim($data['description']) : null);
        }
    }
}
