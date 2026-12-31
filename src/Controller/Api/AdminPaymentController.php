<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Payment;
use App\Enum\PaymentType;
use App\Repository\PaymentRepository;
use App\Service\AuditLoggerService;
use App\Service\PaymentService;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/admin/payments')]
#[OA\Tag(name: 'Admin')]
class AdminPaymentController extends AbstractController
{
    public function __construct(
        private readonly PaymentRepository $paymentRepository,
        private readonly PaymentService $paymentService,
        private readonly AuditLoggerService $auditLogger,
    ) {}

    #[OA\Parameter(name: 'type', in: 'query', description: 'Filter nach Zahlungsart (deposit, final)', schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'status', in: 'query', description: 'Filter nach Rechnungsstatus (open, paid, cancelled)', schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Rechnungen für An- und Abschlusszahlungen')]
    #[Route('', name: 'api_admin_payments_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $criteria = [];

        $type = $request->query->get('type');
        if (\is_string($type) && '' !== $type) {
            if (PaymentType::tryFrom($type) === null) {
                return $this->json(['success' => false, 'error' => 'INVALID_PAYMENT_TYPE', 'message' => 'Ungültige Zahlungsart.'], Response::HTTP_BAD_REQUEST);
            }
            $criteria['type'] = $type;
        }

        $status = $request->query->get('status');
        if (\is_string($status) && '' !== $status) {
            if (!\in_array($status, ['open', 'paid', 'cancelled'], true)) {
                return $this->json(['success' => false, 'error' => 'INVALID_STATUS', 'message' => 'Ungültiger Rechnungsstatus.'], Response::HTTP_BAD_REQUEST);
            }
            $criteria['status'] = $status;
        }

        $payments = $criteria === []
            ? $this->paymentRepository->findLatest(300)
            : $this->paymentRepository->findBy($criteria, ['createdAt' => 'DESC'], 300);

        return $this->json(['data' => array_map(fn (Payment $p) => $this->serialize($p), $payments)]);
    }

    #[OA\Response(response: 200, description: 'Rechnung als gerendertes HTML über die Rechnungsvorlage')]
    #[OA\Response(response: 404, description: 'Rechnung nicht gefunden')]
    #[Route('/{id}/invoice', name: 'api_admin_payment_invoice', methods: ['GET'], requirements: ['id' => '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}'])]
    public function invoice(string $id): Response
    {
        $payment = $this->paymentRepository->find($id);
        if (!$payment) {
            return $this->json(['success' => false, 'error' => 'PAYMENT_NOT_FOUND', 'message' => 'Rechnung nicht gefunden.'], Response::HTTP_NOT_FOUND);
        }

        $rendered = $this->paymentService->renderInvoice($payment, $payment->getBooking());

        return new Response($rendered['body'] ?? '', Response::HTTP_OK, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    #[OA\Parameter(name: 'type', in: 'query', description: 'Filter nach Zahlungsart (deposit, final)', schema: new OA\Schema(type: 'string'))]
    #[OA\Parameter(name: 'status', in: 'query', description: 'Filter nach Rechnungsstatus (open, paid, cancelled)', schema: new OA\Schema(type: 'string'))]
    #[OA\Response(response: 200, description: 'Rechnungen als CSV-Datei (Semikolon-getrennt, UTF-8 BOM für Excel)')]
    #[Route('/export.csv', name: 'api_admin_payments_export', methods: ['GET'])]
    public function exportCsv(Request $request): Response
    {
        $criteria = [];
        $type = $request->query->get('type');
        if (\is_string($type) && '' !== $type && PaymentType::tryFrom($type) !== null) {
            $criteria['type'] = $type;
        }
        $status = $request->query->get('status');
        if (\is_string($status) && '' !== $status && \in_array($status, ['open', 'paid', 'cancelled'], true)) {
            $criteria['status'] = $status;
        }

        $payments = $criteria === []
            ? $this->paymentRepository->findLatest(5000)
            : $this->paymentRepository->findBy($criteria, ['createdAt' => 'DESC'], 5000);

        $this->auditLogger->logSecurityEvent('ADMIN_PAYMENTS_EXPORTED', ['count' => \count($payments), 'filter' => $criteria]);

        $csv = $this->buildCsv($payments);

        return new Response($csv, Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="rechnungen-export.csv"',
        ]);
    }

    /**
     * @param Payment[] $payments
     */
    private function buildCsv(array $payments): string
    {
        $handle = fopen('php://temp', 'w+');
        if ($handle === false) {
            return '';
        }
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, [
            'Rechnungsnummer',
            'Art',
            'Status',
            'Buchungsreferenz',
            'Gast',
            'E-Mail',
            'Wohnung',
            'Anreise',
            'Abreise',
            'Gesamtpreis (EUR)',
            'Rechnungsbetrag (EUR)',
            'Faellig am',
            'Bezahlt am',
            'Erstellt am',
        ], ';');

        foreach ($payments as $payment) {
            $booking = $payment->getBooking();
            fputcsv($handle, [
                $payment->getInvoiceNumber(),
                $payment->getType() === PaymentType::DEPOSIT->value ? 'Anzahlung' : 'Abschlusszahlung',
                $payment->getStatus(),
                $booking->getBookingHash(),
                $booking->getGuestName(),
                $booking->getGuestEmail(),
                $booking->getRoom()->getName(),
                $booking->getStartDate()->format('d.m.Y'),
                $booking->getEndDate()->format('d.m.Y'),
                number_format((float) $booking->getTotalPrice(), 2, ',', ''),
                number_format((float) $payment->getAmount(), 2, ',', ''),
                $payment->getDueDate()?->format('d.m.Y') ?? '',
                $payment->getPaidAt()?->format('d.m.Y H:i') ?? '',
                $payment->getCreatedAt()->format('d.m.Y H:i'),
            ], ';');
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    private function serialize(Payment $payment): array
    {
        $booking = $payment->getBooking();

        return [
            'id' => $payment->getId()?->toRfc4122(),
            'invoice_number' => $payment->getInvoiceNumber(),
            'type' => $payment->getType(),
            'type_label' => $payment->getType() === PaymentType::DEPOSIT->value ? 'Anzahlung' : 'Abschlusszahlung',
            'status' => $payment->getStatus(),
            'amount' => $payment->getAmount(),
            'due_date' => $payment->getDueDate()?->format('Y-m-d'),
            'paid_at' => $payment->getPaidAt()?->format('c'),
            'created_at' => $payment->getCreatedAt()->format('c'),
            'booking' => [
                'id' => $booking->getId()?->toRfc4122(),
                'booking_hash' => $booking->getBookingHash(),
                'guest_name' => $booking->getGuestName(),
                'room_name' => $booking->getRoom()->getName(),
                'start_date' => $booking->getStartDate()->format('Y-m-d'),
                'end_date' => $booking->getEndDate()->format('Y-m-d'),
                'total_price' => $booking->getTotalPrice(),
                'booking_status' => $booking->getStatus(),
            ],
        ];
    }
}
