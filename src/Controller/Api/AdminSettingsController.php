<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Service\SettingsService;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/api/admin/settings')]
#[OA\Tag(name: 'Admin')]
class AdminSettingsController extends AbstractController
{
    public function __construct(
        private readonly SettingsService $settingsService,
    ) {}

    #[OA\Response(response: 200, description: 'Alle pflegbaren Betriebseinstellungen mit aktuellem Wert, Default und Beschreibung')]
    #[Route('', name: 'api_admin_settings_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return $this->json(['data' => array_values($this->settingsService->all())]);
    }

    #[OA\Response(response: 200, description: 'Einstellungen aktualisiert')]
    #[OA\Response(response: 400, description: 'Unbekannter Key oder ungültiger Wert')]
    #[Route('', name: 'api_admin_settings_update', methods: ['PUT'])]
    public function update(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->json(['success' => false, 'error' => 'INVALID_BODY', 'message' => 'Ungültiger Request-Body.'], Response::HTTP_BAD_REQUEST);
        }

        $errors = [];
        foreach ($data as $key => $value) {
            if (!$this->settingsService->isWhitelisted((string) $key)) {
                $errors[(string) $key] = 'Unbekannter oder nicht pflegbarer Setting-Key.';
                continue;
            }
            $errors = array_merge($errors, $this->settingsService->set((string) $key, $value));
        }

        if ($errors) {
            return $this->json([
                'success' => false,
                'error' => 'VALIDATION_ERROR',
                'errors' => $errors,
                'message' => implode(' ', $errors),
            ], Response::HTTP_BAD_REQUEST);
        }

        return $this->json(['success' => true, 'data' => array_values($this->settingsService->all())]);
    }
}
