<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\Booking;
use App\Entity\BookingService;
use App\Entity\Room;
use App\Entity\SeasonPrice;
use App\Entity\Service;
use App\Entity\ServiceSeasonPrice;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Zentrale Serialisierung der Admin-API-Antworten (Buchungen, Zimmer, Saisons).
 */
class AdminSerializer
{
    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {}

    public function serializeBooking(Booking $booking): array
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
            'extra_beds' => $booking->getExtraBeds(),
            'services' => array_map(fn (BookingService $bs) => $this->serializeBookingService($bs), $booking->getBookingServices()->getValues()),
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

    public function serializeRoom(Room $room): array
    {
        return [
            'id' => $room->getId()?->toRfc4122(),
            'name' => $room->getName(),
            'slug' => $room->getSlug(),
            'capacity' => $room->getCapacity(),
            'extra_beds' => $room->getExtraBeds(),
            'extra_bed_price' => $room->getExtraBedPrice(),
            'basePrice' => $room->getBasePrice(),
            'cleaningFee' => $room->getCleaningFee(),
            'sizeSqm' => $room->getSizeSqm(),
            'floor' => $room->getFloor(),
            'default_min_stay_nights' => $room->getDefaultMinStayNights(),
            'shortDescription' => $room->getShortDescription(),
            'description' => $room->getDescription(),
            'amenities' => $room->getAmenities(),
            'features' => $room->getFeatures(),
            'images' => $room->getImages(),
            'isActive' => $room->isActive(),
            'channels' => [
                'booking_com' => [
                    'ical_url' => $room->getIcalUrlBooking(),
                    'extranet_url' => $room->getBookingComExtranetUrl(),
                    'last_sync' => $room->getLastSyncBooking()?->format('c'),
                    'last_error' => $room->getLastSyncErrorBooking(),
                ],
                'homeaway' => [
                    'ical_url' => $room->getIcalUrlHomeaway(),
                    'last_sync' => $room->getLastSyncHomeaway()?->format('c'),
                    'last_error' => $room->getLastSyncErrorHomeaway(),
                ],
                'google' => [
                    'ical_url' => $room->getIcalUrlGoogle(),
                    'last_sync' => $room->getLastSyncGoogle()?->format('c'),
                    'last_error' => $room->getLastSyncErrorGoogle(),
                ],
            ],
            'ical_export' => [
                'url' => $this->urlGenerator->generate('ical_export', [
                    'slug' => $room->getSlug(),
                    'token' => $room->getIcalExportToken(),
                ], UrlGeneratorInterface::ABSOLUTE_URL),
            ],
        ];
    }

    public function serializeSeason(SeasonPrice $season): array
    {
        return [
            'id' => $season->getId()?->toRfc4122(),
            'room_id' => $season->getRoom()->getId()?->toRfc4122(),
            'name' => $season->getName(),
            'start_date' => $season->getStartDate()->format('Y-m-d'),
            'end_date' => $season->getEndDate()->format('Y-m-d'),
            'price_per_night' => $season->getPricePerNight(),
            'extra_bed_price' => $season->getExtraBedPrice(),
            'cleaning_fee' => $season->getCleaningFee(),
            'min_stay_nights' => $season->getMinStayNights(),
        ];
    }

    public function serializeService(Service $service, ?int $roomCount = null): array
    {
        $data = [
            'id' => $service->getId()?->toRfc4122(),
            'name' => $service->getName(),
            'description' => $service->getDescription(),
            'pricing_type' => $service->getPricingType()->value,
            'pricing_type_label' => $service->getPricingType()->label(),
            'base_price' => $service->getBasePrice(),
            'is_required' => $service->isRequired(),
            'isActive' => $service->isActive(),
        ];

        if ($roomCount !== null) {
            $data['room_count'] = $roomCount;
        }

        return $data;
    }

    public function serializeServiceOverride(ServiceSeasonPrice $override): array
    {
        return [
            'id' => $override->getId()?->toRfc4122(),
            'service_id' => $override->getService()->getId()?->toRfc4122(),
            'season_id' => $override->getSeasonPrice()->getId()?->toRfc4122(),
            'season_name' => $override->getSeasonPrice()->getName(),
            'start_date' => $override->getSeasonPrice()->getStartDate()->format('Y-m-d'),
            'end_date' => $override->getSeasonPrice()->getEndDate()->format('Y-m-d'),
            'price' => $override->getPrice(),
        ];
    }

    public function serializeBookingService(BookingService $bookingService): array
    {
        return [
            'id' => $bookingService->getId()?->toRfc4122(),
            'service_id' => $bookingService->getService()?->getId()?->toRfc4122(),
            'name' => $bookingService->getServiceName(),
            'pricing_type' => $bookingService->getPricingType()->value,
            'unit_price' => $bookingService->getUnitPrice(),
            'quantity' => $bookingService->getQuantity(),
            'total_price' => $bookingService->getTotalPrice(),
        ];
    }
}
