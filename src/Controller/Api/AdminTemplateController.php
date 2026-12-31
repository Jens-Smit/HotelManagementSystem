<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Service\AuditLoggerService;
use App\Service\TemplateService;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin/templates')]
#[OA\Tag(name: 'Admin')]
class AdminTemplateController extends AbstractController
{
    public function __construct(
        private readonly TemplateService $templateService,
        private readonly AuditLoggerService $auditLogger,
    ) {}

    #[OA\Response(response: 200, description: 'Alle E-Mail- und Rechnungsvorlagen mit Platzhaltern und aktuellem Inhalt')]
    #[Route('', name: 'api_admin_templates_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $result = [];
        foreach ($this->templateService->defaults() as $key => $meta) {
            $template = $this->templateService->getTemplate($key);
            $result[] = [
                'key' => $key,
                'name' => $template->getName(),
                'type' => $template->getType(),
                'subject' => $template->getSubject(),
                'body' => $template->getBody(),
                'description' => $meta['description'],
                'placeholders' => $meta['placeholders'],
                'updated_at' => $template->getUpdatedAt()->format('c'),
            ];
        }

        return $this->json(['data' => $result]);
    }

    #[OA\Response(response: 200, description: 'Vorlage aktualisiert (Betreff und Inhalt)')]
    #[OA\Response(response: 400, description: 'Unbekannter Vorlage-Schlüssel oder ungültige Werte')]
    #[Route('/{key}', name: 'api_admin_templates_update', methods: ['PUT'], requirements: ['key' => '[a-z0-9_]+'])]
    public function update(string $key, Request $request): JsonResponse
    {
        if (!$this->templateService->isKnownKey($key)) {
            return $this->json(['success' => false, 'error' => 'UNKNOWN_TEMPLATE', 'message' => 'Unbekannte Vorlage.'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->json(['success' => false, 'error' => 'INVALID_BODY', 'message' => 'Ungültiger Request-Body.'], Response::HTTP_BAD_REQUEST);
        }

        $body = $data['body'] ?? null;
        if (!\is_string($body) || trim($body) === '') {
            return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Der Vorlagentext darf nicht leer sein.'], Response::HTTP_BAD_REQUEST);
        }
        if (mb_strlen($body) > 20000) {
            return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Der Vorlagentext ist zu lang.'], Response::HTTP_BAD_REQUEST);
        }

        $subject = $data['subject'] ?? null;
        if ($subject !== null && (!\is_string($subject) || mb_strlen($subject) > 200)) {
            return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Ungültiger Betreff (max. 200 Zeichen).'], Response::HTTP_BAD_REQUEST);
        }

        $template = $this->templateService->getTemplate($key);
        $type = $template->getType();
        if ($type === TemplateService::TYPE_EMAIL && (!\is_string($subject) || trim($subject) === '')) {
            return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'E-Mail-Vorlagen benötigen einen Betreff.'], Response::HTTP_BAD_REQUEST);
        }

        $template->setSubject(\is_string($subject) && trim($subject) !== '' ? trim($subject) : null);
        $template->setBody($body);

        $this->templateService->saveTemplate($template);

        $this->auditLogger->logSecurityEvent('ADMIN_TEMPLATE_UPDATED', [
            'template_key' => $key,
        ]);

        return $this->json(['success' => true]);
    }
}
