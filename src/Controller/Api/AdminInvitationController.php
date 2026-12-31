<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\User;
use App\Repository\AdminInvitationRepository;
use App\Service\InvitationService;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Verwaltung von Einladungslinks für weitere Admin-Konten.
 * Nur Admins dürfen Einladungen erstellen, ansehen oder widerrufen.
 */
#[Route('/api/admin/invitations')]
class AdminInvitationController extends AbstractController
{
    public function __construct(
        private readonly InvitationService $invitationService,
        private readonly AdminInvitationRepository $invitationRepository,
    ) {}

    #[Route('', name: 'api_admin_invitations_list', methods: ['GET'])]
    #[OA\Get(
        path: '/api/admin/invitations',
        summary: 'Einladungen auflisten',
        tags: ['Admin'],
        responses: [
            new OA\Response(response: 200, description: 'Liste aller Einladungen'),
            new OA\Response(response: 403, description: 'Kein Admin-Zugriff'),
        ]
    )]
    public function list(): JsonResponse
    {
        $invitations = $this->invitationRepository->findBy([], ['createdAt' => 'DESC']);

        $data = array_map(static fn ($invitation) => [
            'id' => $invitation->getId(),
            'email' => $invitation->getEmail(),
            'createdAt' => $invitation->getCreatedAt()->format('Y-m-d H:i:s'),
            'expiresAt' => $invitation->getExpiresAt()->format('Y-m-d H:i:s'),
            'usedAt' => $invitation->getUsedAt()?->format('Y-m-d H:i:s'),
            'status' => $invitation->isUsed() ? 'used' : ($invitation->isExpired() ? 'expired' : 'open'),
            'invitedBy' => $invitation->getInvitedBy()?->getEmail(),
        ], $invitations);

        return new JsonResponse(['data' => $data]);
    }

    #[Route('', name: 'api_admin_invitations_create', methods: ['POST'])]
    #[OA\Post(
        path: '/api/admin/invitations',
        summary: 'Einladung für einen weiteren Admin erstellen',
        description: 'Erstellt eine einmalige Einladung und versendet den Registrierungslink per E-Mail.',
        tags: ['Admin'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email'],
                properties: [
                    new OA\Property(property: 'email', type: 'string', format: 'email'),
                ]
            )
        ),
        responses: [
            new OA\Response(response: 201, description: 'Einladung erstellt'),
            new OA\Response(response: 400, description: 'Ungültige Eingabe'),
        ]
    )]
    public function create(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['error' => 'Nicht authentifiziert.'], 401);
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || !isset($data['email'])) {
            return new JsonResponse(['error' => 'E-Mail ist erforderlich.'], 400);
        }

        try {
            $invitation = $this->invitationService->create((string) $data['email'], $user);
        } catch (BadRequestHttpException $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }

        return new JsonResponse([
            'message' => 'Einladung erstellt und per E-Mail versendet.',
            'invitation' => [
                'id' => $invitation->getId(),
                'email' => $invitation->getEmail(),
                'expiresAt' => $invitation->getExpiresAt()->format('Y-m-d H:i:s'),
            ],
        ], 201);
    }

    #[Route('/{id}', name: 'api_admin_invitations_delete', methods: ['DELETE'])]
    #[OA\Delete(
        path: '/api/admin/invitations/{id}',
        summary: 'Einladung widerrufen',
        tags: ['Admin'],
        responses: [
            new OA\Response(response: 200, description: 'Einladung gelöscht'),
            new OA\Response(response: 404, description: 'Einladung nicht gefunden'),
        ]
    )]
    public function delete(int $id): JsonResponse
    {
        $invitation = $this->invitationRepository->find($id);

        if ($invitation === null) {
            return new JsonResponse(['error' => 'Einladung nicht gefunden.'], 404);
        }

        $this->invitationRepository->remove($invitation, true);

        return new JsonResponse(['message' => 'Einladung gelöscht.']);
    }
}
