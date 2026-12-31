<?php
declare(strict_types=1);

namespace App\Service;

use App\Entity\Room;
use App\Repository\BookingRepository;
use Psr\Log\LoggerInterface;

class AvailabilityService
{
    public function __construct(
        private BookingRepository $bookingRepository,
        private ICalSyncService $icalSyncService,
        private SettingsService $settingsService,
        private LoggerInterface $logger,
    ) {}

    public function checkRoomAvailability(
        Room $room,
        \DateTimeInterface $start,
        \DateTimeInterface $end,
        bool $realTimeCheck = false
    ): array {
        $result = [
            'available' => true,
            'room_id' => $room->getId()?->toRfc4122(),
            'room_name' => $room->getName(),
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
            'checks_performed' => [],
        ];

        // 1. Check internal database
        $conflicts = $this->bookingRepository->findConflicts(
            $room->getId()?->toRfc4122(),
            $start,
            $end
        );

        $result['checks_performed'][] = 'internal_database';

        if (!empty($conflicts)) {
            $result['available'] = false;
            $result['conflict_reason'] = 'internal_booking';
            $result['conflict_details'] = array_map(
                fn($b) => [
                    'booking_id' => $b->getId()?->toRfc4122(),
                    'source' => $b->getSource(),
                    'start' => $b->getStartDate()->format('Y-m-d'),
                    'end' => $b->getEndDate()->format('Y-m-d'),
                ],
                $conflicts
            );
            return $result;
        }

        // 2. Real-time iCal check (if requested)
        if ($realTimeCheck) {
            $channels = [
                ['url' => $room->getIcalUrlBooking(), 'key' => 'booking_com', 'check' => 'booking_com_ical', 'failed' => 'booking_com_ical_failed', 'conflict' => 'booking_com_reservation', 'label' => 'Booking.com'],
                ['url' => $room->getIcalUrlHomeaway(), 'key' => 'homeaway', 'check' => 'homeaway_ical', 'failed' => 'homeaway_ical_failed', 'conflict' => 'homeaway_reservation', 'label' => 'HomeAway'],
                ['url' => $room->getIcalUrlGoogle(), 'key' => 'google', 'check' => 'google_ical', 'failed' => 'google_ical_failed', 'conflict' => 'google_reservation', 'label' => 'Google Kalender'],
            ];

            foreach ($channels as $channel) {
                if (!$channel['url']) {
                    continue;
                }

                try {
                    $available = $this->icalSyncService->checkAvailability($channel['url'], $start, $end);

                    $result['checks_performed'][] = $channel['check'];

                    if (!$available) {
                        $result['available'] = false;
                        $result['conflict_reason'] = $channel['conflict'];
                        return $result;
                    }
                } catch (\Exception $e) {
                    $this->logger->error(sprintf('%s availability check failed', $channel['label']), [
                        'room_id' => $room->getId()?->toRfc4122(),
                        'error' => $e->getMessage(),
                    ]);
                    $result['checks_performed'][] = $channel['failed'];

                    if ($this->settingsService->getBookingFailStrategy() === 'closed') {
                        $result['available'] = false;
                        $result['conflict_reason'] = 'check_failed';
                        return $result;
                    }
                }
            }
        }

        $result['last_checked'] = (new \DateTime())->format('c');
        return $result;
    }
}
