<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Booking;
use App\Enum\BookingStatus;
use App\Repository\BookingRepository;
use App\Service\AdminSerializer;
use App\Service\AuditLoggerService;
use App\Service\PaymentService;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin')]
#[OA\Tag(name: 'Admin')]
class AdminController extends AbstractController
{
    public function __construct(
        private readonly BookingRepository $bookingRepository,
        private readonly EntityManagerInterface $em,
        private readonly PaymentService $paymentService,
        private readonly AuditLoggerService $auditLogger,
        private readonly AdminSerializer $serializer,
    ) {}

    #[OA\Parameter(name: 'page', in: 'query', description: 'Seitenzahl', schema: new OA\Schema(type: 'integer', default: 1))]
    #[OA\Parameter(name: 'limit', in: 'query', description: 'Ergebnisse pro Seite', schema: new OA\Schema(type: 'integer', default: 20))]
    #[OA\Parameter(name: 'status', in: 'query', description: 'Filter nach Buchungsstatus (pending, confirmed, cancelled, blocked)', schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Liste aller Buchungen')]
    #[OA\Response(response: 403, description: 'Kein Admin-Zugriff')]
    #[Route('/bookings', name: 'api_admin_bookings_list', methods: ['GET'])]
    public function listBookings(Request $request): JsonResponse
    {
        $page = max(1, $request->query->getInt('page', 1));
        $limit = min(100, max(1, $request->query->getInt('limit', 20)));
        $status = $request->query->get('status');

        $criteria = [];
        if (null !== $status && '' !== $status) {
            if (!BookingStatus::tryFrom($status)) {
                return $this->json([
                    'success' => false,
                    'error' => 'INVALID_STATUS',
                    'message' => 'Ungültiger Buchungsstatus.',
                ], Response::HTTP_BAD_REQUEST);
            }
            $criteria['status'] = $status;
        }

        $offset = ($page - 1) * $limit;
        $bookings = $this->bookingRepository->findBy($criteria, ['startDate' => 'DESC'], $limit, $offset);
        $total = $this->bookingRepository->count($criteria);

        return $this->json([
            'data' => array_map(fn (Booking $b) => $this->serializer->serializeBooking($b), array_values($bookings)),
            'meta' => [
                'current_page' => $page,
                'items_per_page' => $limit,
                'total_items' => $total,
                'total_pages' => (int) ceil($total / $limit),
            ],
        ]);
    }


    #[OA\Response(response: 200, description: 'Buchungsstatus aktualisiert')]
    #[OA\Response(response: 400, description: 'Ungültiger Status')]
    #[OA\Response(response: 404, description: 'Buchung nicht gefunden')]
    #[Route('/bookings/{id}/status', name: 'api_admin_booking_status', methods: ['PATCH'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function updateBookingStatus(string $id, Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        $status = $data['status'] ?? null;

        if (!\is_string($status) || null === BookingStatus::tryFrom($status)) {
            return $this->json([
                'success' => false,
                'error' => 'INVALID_STATUS',
                'message' => 'Ungültiger Buchungsstatus.',
            ], Response::HTTP_BAD_REQUEST);
        }

        $booking = $this->bookingRepository->find($id);
        if (!$booking) {
            return $this->json([
                'success' => false,
                'error' => 'BOOKING_NOT_FOUND',
                'message' => 'Buchung nicht gefunden.',
            ], Response::HTTP_NOT_FOUND);
        }

        $booking->setStatus($status);
        if ($status === BookingStatus::CANCELLED->value) {
            $this->paymentService->cancelOpenInvoices($booking);
        }
        $this->em->flush();

        $this->auditLogger->logSecurityEvent('ADMIN_BOOKING_STATUS_CHANGED', [
            'booking_id' => $id,
            'status' => $status,
        ]);

        return $this->json(['success' => true, 'data' => $this->serializer->serializeBooking($booking)]);
    }


}
