<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Booking;
use App\Entity\GuestAccessToken;
use App\Entity\Payment;
use App\Enum\BookingStatus;
use App\Repository\BookingRepository;
use App\Repository\PaymentRepository;
use App\Service\CancellationPolicyService;
use App\Service\MagicLinkService;
use App\Service\PaymentService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Psr\Log\LoggerInterface;

/**
 * Gäste-Bereich: Zugang per Magic-Link (15 Minuten gültig).
 * Der Token wird nur gegen aktive, eigene Buchungen geprüft;
 * ohne anstehende oder laufende Reise wird kein Link versendet.
 */
#[Route('/api/guest')]
class GuestAuthController extends AbstractController
{
    public function __construct(
        private readonly MagicLinkService $magicLinkService,
        private readonly BookingRepository $bookingRepository,
        private readonly PaymentRepository $paymentRepository,
        private readonly CancellationPolicyService $cancellationPolicyService,
        private readonly PaymentService $paymentService,
        private readonly EntityManagerInterface $em,
        LoggerInterface $logger,
        #[\Symfony\Component\DependencyInjection\Attribute\Autowire(service: 'limiter.password_reset_limiter')]
        private readonly RateLimiterFactory $magicLinkLimiter,
    ) {
        $this->logger = $logger;
    }

    private readonly LoggerInterface $logger;

    #[Route('/magic-link', name: 'api_guest_magic_link', methods: ['POST'])]
    #[OA\Post(
        path: '/api/guest/magic-link',
        summary: 'Magic-Link für Gäste anfordern',
        description: 'Versendet – sofern für die E-Mail eine anstehende oder laufende Reise existiert – einen 15 Minuten gültigen Zugangslink zum Gäste-Bereich. Ohne aktive Reise erfolgt kein Versand.',
        tags: ['Guest'],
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
            new OA\Response(response: 200, description: 'Anfrage entgegengenommen (kein Rückschluss auf existierende Reisen)'),
            new OA\Response(response: 429, description: 'Zu viele Anfragen'),
        ]
    )]
    public function requestMagicLink(Request $request): JsonResponse
    {
        $limiter = $this->magicLinkLimiter->create($request->getClientIp() ?? '');
        if (!$limiter->consume(1)->isAccepted()) {
            return new JsonResponse(['error' => 'Zu viele Anfragen. Bitte später erneut.'], 429);
        }

        $data = json_decode($request->getContent(), true);
        $email = is_array($data) && isset($data['email']) ? trim((string) $data['email']) : '';

        if ($email === '') {
            return new JsonResponse(['error' => 'E-Mail ist erforderlich.'], 400);
        }

        $activeBookings = $this->bookingRepository->findActiveByGuestEmail(strtolower($email));
        if ($activeBookings === []) {
            $this->logger->info('Magic-Link ohne aktive Reise angefordert – kein Versand', [
                'guest' => \App\Support\PiiMask::email($email),
            ]);
        } else {
            $this->magicLinkService->requestForEmail($email);
        }

        return new JsonResponse([
            'message' => 'Sofern eine anstehende oder laufende Reise vorliegt, wurde eine E-Mail mit Ihrem Zugangslink versendet.',
        ]);
    }

    #[Route('/session', name: 'api_guest_session', methods: ['GET'])]
    public function session(Request $request): JsonResponse
    {
        $accessToken = $this->requireValidToken($request);

        return new JsonResponse([
            'guest' => [
                'email' => $accessToken->getGuestEmail(),
                'expiresAt' => $accessToken->getExpiresAt()->format(\DateTimeInterface::ATOM),
            ],
        ]);
    }

    #[Route('/bookings', name: 'api_guest_bookings', methods: ['GET'])]
    public function bookings(Request $request): JsonResponse
    {
        $accessToken = $this->requireValidToken($request);
        $bookings = $this->bookingRepository->findActiveByGuestEmail($accessToken->getGuestEmail());

        return new JsonResponse([
            'data' => array_map(
                fn (Booking $booking) => $this->serializeBooking($booking),
                $bookings
            ),
        ]);
    }

    #[Route('/bookings/{id}/cancellation-conditions', name: 'api_guest_cancellation_conditions', methods: ['GET'])]
    public function cancellationConditions(Request $request, string $id): JsonResponse
    {
        $accessToken = $this->requireValidToken($request);
        $booking = $this->findOwnBooking($accessToken, $id);

        return new JsonResponse([
            'data' => $this->cancellationPolicyService->getConditions($booking),
        ]);
    }

    #[Route('/bookings/{id}/cancel', name: 'api_guest_cancel', methods: ['POST'])]
    public function cancel(Request $request, string $id): JsonResponse
    {
        $accessToken = $this->requireValidToken($request);
        $booking = $this->findOwnBooking($accessToken, $id);

        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || ($data['confirm'] ?? false) !== true) {
            $conditions = $this->cancellationPolicyService->getConditions($booking);

            return new JsonResponse([
                'error' => 'CONFIRMATION_REQUIRED',
                'message' => 'Bitte bestätigen Sie die Stornierung einschließlich der geltenden Konditionen.',
                'conditions' => $conditions,
            ], 400);
        }

        if ($booking->getStatus() === BookingStatus::CANCELLED->value) {
            return new JsonResponse([
                'error' => 'ALREADY_CANCELLED',
                'message' => 'Diese Buchung ist bereits storniert.',
            ], 400);
        }

        $conditions = $this->cancellationPolicyService->getConditions($booking);

        $booking->setStatus(BookingStatus::CANCELLED->value);
        $this->paymentService->cancelOpenInvoices($booking);

        $this->em->persist($booking);

        try {
            $this->em->flush();
        } catch (UniqueConstraintViolationException) {
            return new JsonResponse([
                'error' => 'CANCELLATION_CONFLICT',
                'message' => 'Für diesen Zeitraum existiert bereits eine stornierte Buchung.',
            ], 409);
        }

        $this->logger->info('Buchung vom Gast storniert', [
            'booking' => $booking->getBookingHash(),
            'guest' => \App\Support\PiiMask::email($booking->getGuestEmail()),
            'feePercent' => $conditions['applicable']['percent'],
        ]);

        return new JsonResponse([
            'message' => 'Buchung erfolgreich storniert.',
            'cancellation' => [
                'feePercent' => $conditions['applicable']['percent'],
                'feeAmount' => $conditions['applicable']['fee'],
            ],
        ]);
    }

    private function requireValidToken(Request $request): GuestAccessToken
    {
        $token = $this->extractToken($request);
        if ($token === null) {
            throw new AccessDeniedHttpException('Kein gültiger Gäste-Zugangslink.');
        }

        $accessToken = $this->magicLinkService->findValidToken($token);
        if ($accessToken === null) {
            throw new AccessDeniedHttpException('Zugangslink ist ungültig oder abgelaufen.');
        }

        return $accessToken;
    }

    private function extractToken(Request $request): ?string
    {
        $authHeader = $request->headers->get('Authorization', '');
        if (preg_match('/^Guest\s+(\S+)$/i', $authHeader, $matches)) {
            return $matches[1];
        }

        $queryToken = $request->query->get('token');
        return is_string($queryToken) && $queryToken !== '' ? $queryToken : null;
    }

    private function findOwnBooking(GuestAccessToken $accessToken, string $id): Booking
    {
        $booking = $this->bookingRepository->find($id);

        if (!$booking instanceof Booking) {
            throw new NotFoundHttpException('Buchung nicht gefunden.');
        }

        if (strtolower($booking->getGuestEmail()) !== strtolower($accessToken->getGuestEmail())) {
            throw new AccessDeniedHttpException('Diese Buchung gehört nicht zu Ihrem Zugang.');
        }

        return $booking;
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeBooking(Booking $booking): array
    {
        $payments = array_map(
            static fn (Payment $payment) => [
                'invoiceNumber' => $payment->getInvoiceNumber(),
                'type' => $payment->getType(),
                'amount' => $payment->getAmount(),
                'status' => $payment->getStatus(),
                'dueDate' => $payment->getDueDate()?->format('Y-m-d'),
            ],
            $this->paymentRepository->findBy(['booking' => $booking])
        );

        return [
            'id' => (string) $booking->getId(),
            'reference' => $booking->getBookingHash(),
            'room' => $booking->getRoom()->getName(),
            'startDate' => $booking->getStartDate()->format('Y-m-d'),
            'endDate' => $booking->getEndDate()->format('Y-m-d'),
            'guestName' => $booking->getGuestName(),
            'guestCount' => $booking->getGuestCount(),
            'totalPrice' => $booking->getTotalPrice(),
            'status' => $booking->getStatus(),
            'paymentStatus' => $booking->getPaymentStatus(),
            'source' => $booking->getSource(),
            'createdAt' => $booking->getCreatedAt()->format('Y-m-d'),
            'documents' => $payments,
            'cancellationConditions' => $this->cancellationPolicyService->getConditions($booking),
        ];
    }
}
