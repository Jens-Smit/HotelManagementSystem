<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Booking;
use App\Enum\BookingStatus;
use App\Repository\BookingRepository;
use App\Repository\RoomRepository;
use App\Service\AuditLoggerService;
use App\Service\BookingService;
use App\Service\PaymentService;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

#[Route('/api/admin/bookings')]
#[OA\Tag(name: 'Admin')]
class AdminBookingController extends AbstractController
{
    public function __construct(
        private readonly BookingRepository $bookingRepository,
        private readonly RoomRepository $roomRepository,
        private readonly BookingService $bookingService,
        private readonly PaymentService $paymentService,
        private readonly AuditLoggerService $auditLogger,
    ) {}

    #[OA\Parameter(name: 'from', in: 'query', description: 'Start des Zeitraums (Y-m-d)', required: true, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'to', in: 'query', description: 'Ende des Zeitraums (Y-m-d)', required: true, schema: new OA\Schema(type: 'string', format: 'date'))]
    #[OA\Parameter(name: 'includeInactive', in: 'query', description: 'Auch deaktivierte Wohnungen anzeigen', schema: new OA\Schema(type: 'boolean', default: false))]
    #[OA\Response(response: 200, description: 'Buchungen je Wohnung für den Zeitraum')]
    #[Route('/calendar', name: 'api_admin_bookings_calendar', methods: ['GET'])]
    public function calendar(Request $request): JsonResponse
    {
        $fromStr = (string) $request->query->get('from');
        $toStr = (string) $request->query->get('to');
        $from = \DateTimeImmutable::createFromFormat('Y-m-d', $fromStr) ?: null;
        $to = \DateTimeImmutable::createFromFormat('Y-m-d', $toStr) ?: null;

        if ($from === null || $from->format('Y-m-d') !== $fromStr) {
            return $this->json(['success' => false, 'error' => 'INVALID_DATES', 'message' => 'Parameter from und to im Format Y-m-d erforderlich.'], Response::HTTP_BAD_REQUEST);
        }
        if ($to === null || $to <= $from) {
            return $this->json(['success' => false, 'error' => 'INVALID_DATES', 'message' => 'to muss nach from liegen.'], Response::HTTP_BAD_REQUEST);
        }

        $includeInactive = $request->query->getBoolean('includeInactive', false);
        $rooms = $includeInactive
            ? $this->roomRepository->findAll()
            : $this->roomRepository->findBy(['isActive' => true]);

        $bookings = $this->bookingRepository->findTouchingRange($from, $to);

        $byRoom = [];
        foreach ($rooms as $room) {
            $byRoom[$room->getId()?->toRfc4122()] = [
                'room' => [
                    'id' => $room->getId()?->toRfc4122(),
                    'name' => $room->getName(),
                    'capacity' => $room->getCapacity(),
                    'isActive' => $room->isActive(),
                ],
                'bookings' => [],
            ];
        }

        foreach ($bookings as $booking) {
            $roomId = $booking->getRoom()->getId()?->toRfc4122();
            if (!isset($byRoom[$roomId])) {
                continue;
            }
            $byRoom[$roomId]['bookings'][] = [
                'id' => $booking->getId()?->toRfc4122(),
                'guest_name' => $booking->getGuestName(),
                'guest_count' => $booking->getGuestCount(),
                'source' => $booking->getSource(),
                'status' => $booking->getStatus(),
                'start_date' => $booking->getStartDate()->format('Y-m-d'),
                'end_date' => $booking->getEndDate()->format('Y-m-d'),
                'total_price' => $booking->getTotalPrice(),
                'notes' => $booking->getNotes(),
            ];
        }

        return $this->json([
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'data' => array_values($byRoom),
        ]);
    }

    #[OA\Response(response: 201, description: 'Manuelle Buchung oder Blockierung angelegt')]
    #[OA\Response(response: 400, description: 'Ungültige Daten')]
    #[OA\Response(response: 409, description: 'Zeitraum belegt')]
    #[Route('', name: 'api_admin_booking_create', methods: ['POST'])]
    public function createBooking(Request $request): JsonResponse
    {
        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->json(['success' => false, 'error' => 'INVALID_BODY', 'message' => 'Ungültiger Request-Body.'], Response::HTTP_BAD_REQUEST);
        }

        $room = $this->roomRepository->find($data['room_id'] ?? '');
        if (!$room) {
            return $this->json(['success' => false, 'error' => 'ROOM_NOT_FOUND', 'message' => 'Wohnung nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $start = \DateTimeImmutable::createFromFormat('Y-m-d', (string) ($data['start_date'] ?? ''));
        $end = \DateTimeImmutable::createFromFormat('Y-m-d', (string) ($data['end_date'] ?? ''));
        if ($start === false || $end === false) {
            return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'start_date und end_date im Format Y-m-d erforderlich.'], Response::HTTP_BAD_REQUEST);
        }

        $status = $data['status'] ?? 'confirmed';
        if (!\is_string($status) || null === BookingStatus::tryFrom($status)) {
            return $this->json(['success' => false, 'error' => 'INVALID_STATUS', 'message' => 'Ungültiger Buchungsstatus.'], Response::HTTP_BAD_REQUEST);
        }

        $guestName = \is_string($data['guest_name'] ?? null) ? trim($data['guest_name']) : '';
        $guestEmail = \is_string($data['guest_email'] ?? null) ? trim($data['guest_email']) : '';
        if ($status !== 'blocked' && ('' === $guestName || '' === $guestEmail)) {
            return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Gastname und E-Mail sind erforderlich.'], Response::HTTP_BAD_REQUEST);
        }
        if ($status === 'blocked') {
            $guestName = '' !== $guestName ? $guestName : 'Blockierung';
            $guestEmail = '' !== $guestEmail ? $guestEmail : 'blocked@local.invalid';
        } elseif (!filter_var($guestEmail, FILTER_VALIDATE_EMAIL)) {
            return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Ungültige E-Mail-Adresse.'], Response::HTTP_BAD_REQUEST);
        }

        $guestCount = $data['guest_count'] ?? null;
        if ($guestCount !== null && !\is_int($guestCount) && !ctype_digit((string) $guestCount)) {
            return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Personenzahl muss eine ganze Zahl sein.'], Response::HTTP_BAD_REQUEST);
        }
        $guestCount = $guestCount !== null ? (int) $guestCount : null;

        $result = $this->bookingService->createManualBooking(
            $room,
            $start,
            $end,
            $guestName,
            $guestEmail,
            \is_string($data['guest_phone'] ?? null) ? $data['guest_phone'] : null,
            $guestCount,
            \is_string($data['notes'] ?? null) ? $data['notes'] : null,
            $status
        );

        if (!$result['success']) {
            $code = match ($result['error'] ?? '') {
                'INTERNAL_CONFLICT', 'EXTERNAL_CONFLICT' => Response::HTTP_CONFLICT,
                'ROOM_NOT_FOUND' => Response::HTTP_NOT_FOUND,
                'EXTERNAL_CHECK_FAILED' => Response::HTTP_SERVICE_UNAVAILABLE,
                default => Response::HTTP_BAD_REQUEST,
            };

            return $this->json(['success' => false, 'error' => $result['error'], 'message' => $result['message'] ?? ''], $code);
        }

        $this->auditLogger->logSecurityEvent('ADMIN_BOOKING_CREATED', [
            'booking_id' => $result['booking']->getId()?->toRfc4122(),
            'room_id' => $room->getId()?->toRfc4122(),
            'status' => $status,
        ]);

        return $this->json(['success' => true, 'data' => $this->serialize($result['booking'])], Response::HTTP_CREATED);
    }

    #[OA\Response(response: 200, description: 'Buchung aktualisiert')]
    #[Route('/{id}', name: 'api_admin_booking_update', methods: ['PATCH'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function updateBooking(string $id, Request $request): JsonResponse
    {
        $booking = $this->bookingRepository->find($id);
        if (!$booking) {
            return $this->json(['success' => false, 'error' => 'BOOKING_NOT_FOUND', 'message' => 'Buchung nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        if (!\is_array($data)) {
            return $this->json(['success' => false, 'error' => 'INVALID_BODY', 'message' => 'Ungültiger Request-Body.'], Response::HTTP_BAD_REQUEST);
        }

        foreach (['guest_name' => 'setGuestName', 'guest_email' => 'setGuestEmail'] as $key => $setter) {
            if (isset($data[$key])) {
                if (!\is_string($data[$key]) || '' === trim($data[$key])) {
                    return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => sprintf('%s darf nicht leer sein.', $key)], Response::HTTP_BAD_REQUEST);
                }
                $booking->{$setter}(trim($data[$key]));
            }
        }
        if (\array_key_exists('guest_phone', $data)) {
            $booking->setGuestPhone(\is_string($data['guest_phone']) && '' !== trim($data['guest_phone']) ? trim($data['guest_phone']) : null);
        }
        if (\array_key_exists('notes', $data)) {
            $booking->setNotes(\is_string($data['notes']) ? $data['notes'] : null);
        }
        if (\array_key_exists('guest_count', $data)) {
            $guestCount = $data['guest_count'];
            if ($guestCount !== null && !\is_int($guestCount) && !ctype_digit((string) $guestCount)) {
                return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Personenzahl muss eine ganze Zahl sein.'], Response::HTTP_BAD_REQUEST);
            }
            $guestCount = $guestCount !== null ? (int) $guestCount : null;
            if ($guestCount !== null && ($guestCount < 1 || $guestCount > $booking->getRoom()->getCapacity())) {
                return $this->json(['success' => false, 'error' => 'INVALID_GUEST_COUNT', 'message' => sprintf('Personenzahl muss zwischen 1 und %d liegen.', $booking->getRoom()->getCapacity())], Response::HTTP_BAD_REQUEST);
            }
            $booking->setGuestCount($guestCount);
        }

        $start = isset($data['start_date']) ? \DateTimeImmutable::createFromFormat('Y-m-d', (string) $data['start_date']) : null;
        $end = isset($data['end_date']) ? \DateTimeImmutable::createFromFormat('Y-m-d', (string) $data['end_date']) : null;
        if (($start === false && isset($data['start_date'])) || ($end === false && isset($data['end_date']))) {
            return $this->json(['success' => false, 'error' => 'VALIDATION_ERROR', 'message' => 'Ungültiges Datum (Format Y-m-d erwartet).'], Response::HTTP_BAD_REQUEST);
        }

        $newStart = $start ?? \DateTimeImmutable::createFromInterface($booking->getStartDate());
        $newEnd = $end ?? \DateTimeImmutable::createFromInterface($booking->getEndDate());

        $result = $this->bookingService->updateBookingDates($booking, $newStart, $newEnd);
        if (!$result['success']) {
            $code = ($result['error'] ?? '') === 'INTERNAL_CONFLICT' ? Response::HTTP_CONFLICT : Response::HTTP_BAD_REQUEST;

            return $this->json(['success' => false, 'error' => $result['error'], 'message' => $result['message'] ?? ''], $code);
        }

        $this->auditLogger->logSecurityEvent('ADMIN_BOOKING_UPDATED', [
            'booking_id' => $booking->getId()?->toRfc4122(),
            'fields' => array_keys($data),
        ]);

        return $this->json(['success' => true, 'data' => $this->serialize($booking)]);
    }

    #[OA\Response(response: 200, description: 'Zahlungseingang (Anzahlung oder Abschlusszahlung) vermerkt')]
    #[OA\Response(response: 400, description: 'Ungültige Zahlungsart oder Zustand')]
    #[OA\Response(response: 404, description: 'Buchung nicht gefunden')]
    #[Route('/{id}/payment', name: 'api_admin_booking_payment', methods: ['PATCH'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function markPaymentReceived(string $id, Request $request): JsonResponse
    {
        $booking = $this->bookingRepository->find($id);
        if (!$booking) {
            return $this->json(['success' => false, 'error' => 'BOOKING_NOT_FOUND', 'message' => 'Buchung nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $data = json_decode($request->getContent(), true);
        $type = \is_array($data) ? ($data['type'] ?? 'deposit') : 'deposit';
        $type = \is_string($type) ? $type : 'deposit';

        $result = $this->paymentService->markPaymentReceived($booking, $type);
        if (!$result['success']) {
            return $this->json(['success' => false, 'error' => $result['error'], 'message' => $result['message'] ?? ''], Response::HTTP_BAD_REQUEST);
        }

        $this->auditLogger->logSecurityEvent('ADMIN_BOOKING_PAYMENT_RECEIVED', [
            'booking_id' => $booking->getId()?->toRfc4122(),
            'payment_type' => $type,
        ]);

        return $this->json(['success' => true, 'data' => $this->serialize($booking)]);
    }

    private function serialize(Booking $booking): array
    {
        return [
            'id' => $booking->getId()?->toRfc4122(),
            'booking_hash' => $booking->getBookingHash(),
            'room' => [
                'id' => $booking->getRoom()->getId()?->toRfc4122(),
                'name' => $booking->getRoom()->getName(),
            ],
            'start_date' => $booking->getStartDate()->format('Y-m-d'),
            'end_date' => $booking->getEndDate()->format('Y-m-d'),
            'guest_name' => $booking->getGuestName(),
            'guest_email' => $booking->getGuestEmail(),
            'guest_phone' => $booking->getGuestPhone(),
            'guest_count' => $booking->getGuestCount(),
            'total_price' => $booking->getTotalPrice(),
            'source' => $booking->getSource(),
            'status' => $booking->getStatus(),
            'payment_status' => $booking->getPaymentStatus(),
            'deposit_amount' => $booking->getDepositAmount(),
            'deposit_due_date' => $booking->getDepositDueDate()?->format('Y-m-d'),
            'deposit_paid_at' => $booking->getDepositPaidAt()?->format('c'),
            'deposit_reminder_sent_at' => $booking->getDepositReminderSentAt()?->format('c'),
            'deposit_cancel_date' => $booking->getDepositCancelDate()?->format('Y-m-d'),
            'deposit_overdue' => $this->paymentService->isOverdue($booking),
            'notes' => $booking->getNotes(),
            'created_at' => $booking->getCreatedAt()->format('c'),
        ];
    }
}
