<?php
declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Booking;
use App\Enum\PaymentType;
use App\Repository\PaymentRepository;
use App\Service\PaymentService;
use App\Service\SettingsService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin-API für Zahlungen: Rechnungsliste, Zahlungseingang abhaken,
 * Rechnungsansicht und CSV-Export.
 */
class AdminPaymentTest extends AdminApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->loginAdmin();
    }

    public function testMarkDepositReceivedViaApi(): void
    {
        $booking = $this->createWaitForPayBooking();

        $this->requestJson('PATCH', '/api/admin/bookings/' . $booking->getId()->toRfc4122() . '/payment', ['type' => 'deposit']);
        $this->assertResponseIsSuccessful();

        $data = $this->responseData();
        $this->assertTrue($data['success']);
        $this->assertSame('deposit_paid', $data['data']['payment_status']);
        $this->assertSame('confirmed', $data['data']['status']);
        $this->assertNotNull($data['data']['deposit_paid_at']);
    }

    public function testMarkDepositReceivedRejectsDoubleBooking(): void
    {
        $booking = $this->createWaitForPayBooking();

        $this->requestJson('PATCH', '/api/admin/bookings/' . $booking->getId()->toRfc4122() . '/payment', ['type' => 'deposit']);
        $this->assertResponseIsSuccessful();

        $this->requestJson('PATCH', '/api/admin/bookings/' . $booking->getId()->toRfc4122() . '/payment', ['type' => 'deposit']);
        $this->assertSame(Response::HTTP_BAD_REQUEST, $this->client->getResponse()->getStatusCode());
        $this->assertSame('ALREADY_PAID', $this->responseData()['error']);
    }

    public function testMarkDepositReceivedRejectsInvalidType(): void
    {
        $booking = $this->createWaitForPayBooking();

        $this->requestJson('PATCH', '/api/admin/bookings/' . $booking->getId()->toRfc4122() . '/payment', ['type' => 'invalid']);
        $this->assertSame(Response::HTTP_BAD_REQUEST, $this->client->getResponse()->getStatusCode());
        $this->assertSame('INVALID_PAYMENT_TYPE', $this->responseData()['error']);
    }

    public function testPaymentsListContainsInvoices(): void
    {
        $booking = $this->createWaitForPayBooking();

        $this->client->request('GET', '/api/admin/payments');
        $this->assertResponseIsSuccessful();

        $data = $this->responseData()['data'];
        $this->assertCount(1, $data);
        $this->assertSame('deposit', $data[0]['type']);
        $this->assertSame('Anzahlung', $data[0]['type_label']);
        $this->assertSame('open', $data[0]['status']);
        $this->assertEquals(120.0, (float) $data[0]['amount']);
        $this->assertSame($booking->getGuestName(), $data[0]['booking']['guest_name']);
    }

    public function testPaymentsListFiltersByType(): void
    {
        $booking = $this->createWaitForPayBooking();

        $this->client->request('GET', '/api/admin/payments?type=final');
        $this->assertResponseIsSuccessful();
        $this->assertSame([], $this->responseData()['data']);

        $this->client->request('GET', '/api/admin/payments?type=deposit');
        $this->assertCount(1, $this->responseData()['data']);

        $this->client->request('GET', '/api/admin/payments?type=nonsense');
        $this->assertSame(Response::HTTP_BAD_REQUEST, $this->client->getResponse()->getStatusCode());
    }

    public function testInvoiceHtmlRendersTemplate(): void
    {
        $booking = $this->createWaitForPayBooking();
        /** @var PaymentRepository $paymentRepository */
        $paymentRepository = $this->client->getContainer()->get(PaymentRepository::class);
        $invoice = $paymentRepository->findOneByBookingAndType($booking, PaymentType::DEPOSIT);

        $this->client->request('GET', '/api/admin/payments/' . $invoice->getId()->toRfc4122() . '/invoice');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('text/html', (string) $this->client->getResponse()->headers->get('Content-Type'));

        $html = $this->client->getResponse()->getContent();
        $this->assertStringContainsString($invoice->getInvoiceNumber(), $html);
        $this->assertStringContainsString($booking->getGuestName(), $html);
        $this->assertStringContainsString('120,00', $html);
    }

    public function testCsvExportContainsInvoices(): void
    {
        $booking = $this->createWaitForPayBooking();

        $this->client->request('GET', '/api/admin/payments/export.csv');
        $response = $this->client->getResponse();
        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename="rechnungen-export.csv"', (string) $response->headers->get('Content-Disposition'));

        $csv = (string) $response->getContent();
        $this->assertStringContainsString('Rechnungsnummer', $csv);
        $this->assertStringContainsString('Anzahlung', $csv);
        $this->assertStringContainsString($booking->getGuestName(), $csv);
        $this->assertStringContainsString('120,00', $csv);
    }

    public function testBookingListContainsPaymentFields(): void
    {
        $booking = $this->createWaitForPayBooking();
        $booking->setDepositDueDate(new \DateTime('-2 days'));
        $em = $this->client->getContainer()->get('doctrine')->getManager();
        $em->flush();

        $this->client->request('GET', '/api/admin/bookings');
        $this->assertResponseIsSuccessful();

        $row = $this->responseData()['data'][0];
        $this->assertSame('wait_for_pay', $row['status']);
        $this->assertSame('wait_for_pay', $row['payment_status']);
        $this->assertEquals(120.0, (float) $row['deposit_amount']);
        $this->assertTrue($row['deposit_overdue']);
    }

    public function testCancellingBookingCancelsOpenDepositInvoice(): void
    {
        $booking = $this->createWaitForPayBooking();

        $this->requestJson('PATCH', '/api/admin/bookings/' . $booking->getId()->toRfc4122() . '/status', ['status' => 'cancelled']);
        $this->assertResponseIsSuccessful();

        /** @var PaymentRepository $paymentRepository */
        $paymentRepository = $this->client->getContainer()->get(PaymentRepository::class);
        $invoice = $paymentRepository->findOneByBookingAndType($booking, PaymentType::DEPOSIT);
        $this->assertSame('cancelled', $invoice->getStatus());
    }

    private function createWaitForPayBooking(): Booking
    {
        $settings = $this->client->getContainer()->get(SettingsService::class);
        $settings->set(SettingsService::KEY_PAYMENT_DEPOSIT_ENABLED, 'on');
        $settings->set(SettingsService::KEY_PAYMENT_DEPOSIT_PERCENT, '30');
        $settings->set(SettingsService::KEY_PAYMENT_DEADLINE_DAYS, '7');

        $room = $this->createRoom('Seeblick', 'seeblick-' . substr(bin2hex(random_bytes(4)), 0, 8));
        $booking = $this->createBooking($room, '2030-07-01', '2030-07-05', 'confirmed');

        /** @var PaymentService $paymentService */
        $paymentService = $this->client->getContainer()->get(PaymentService::class);
        $paymentService->applyDepositPayment($booking, new \DateTimeImmutable('2030-06-01'));

        return $booking;
    }
}
