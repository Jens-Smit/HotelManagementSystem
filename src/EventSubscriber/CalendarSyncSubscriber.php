<?php
declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Room;
use App\Repository\RoomRepository;
use App\Service\ICalSyncService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Lock\LockFactory;

/**
 * Synchronisiert externe Kalender ohne Cron-Job: nach jeder HTTP-Antwort
 * (kernel.terminate) – auch beim Abruf des iCal-Exports – wird maximal ein
 * Zimmer abgeglichen, und zwar das mit dem ältesten Sync-Zeitpunkt. Läuft
 * höchstens alle 15 Minuten und ist über LockFactory gegen parallele Läufe
 * (mehrere FPM-Worker) gesichert.
 */
class CalendarSyncSubscriber implements EventSubscriberInterface
{
    private const MIN_INTERVAL_SECONDS = 900;
    private const LOCK_KEY = 'calendar-sync-subscriber';

    public function __construct(
        private RoomRepository $roomRepository,
        private ICalSyncService $icalSyncService,
        private EntityManagerInterface $entityManager,
        private LockFactory $lockFactory,
        private LoggerInterface $logger,
        private string $cacheDir,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'onKernelTerminate'];
    }

    public function onKernelTerminate(TerminateEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $path = $event->getRequest()->getPathInfo();
        if (str_starts_with($path, '/_') || str_starts_with($path, '/api/doc')) {
            return;
        }

        $throttleFile = $this->cacheDir . '/calendar-sync-last-run';
        $now = time();
        $lastRun = @filemtime($throttleFile) ?: 0;
        if ($now - $lastRun < self::MIN_INTERVAL_SECONDS) {
            return;
        }
        @touch($throttleFile);

        $lock = $this->lockFactory->createLock(self::LOCK_KEY, self::MIN_INTERVAL_SECONDS);
        if (!$lock->acquire()) {
            return;
        }

        try {
            $room = $this->findLeastRecentlySyncedRoom();
            if (!$room) {
                return;
            }

            $newBookings = $this->icalSyncService->syncRoomCalendar($room);
            $this->entityManager->flush();

            if (\count($newBookings) > 0) {
                $this->logger->info('Kalender im Request-Lauf abgeglichen', [
                    'room_id' => $room->getId()?->toRfc4122(),
                    'new_bookings' => \count($newBookings),
                ]);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Automatischer Kalender-Abgleich fehlgeschlagen', [
                'error' => $e->getMessage(),
            ]);
        } finally {
            $lock->release();
        }
    }

    /**
     * Das Zimmer, dessen letzter Abgleich (über alle Kanäle) am längsten
     * zurückliegt; nie abgeglichene Zimmer zuerst.
     */
    private function findLeastRecentlySyncedRoom(): ?Room
    {
        $rooms = $this->roomRepository->findActiveWithAnyCalendarUrl();
        if ($rooms === []) {
            return null;
        }

        $leastRecentlySynced = null;
        $oldestSync = null;

        foreach ($rooms as $room) {
            $sync = $this->lastSyncAt($room);
            if ($oldestSync === null || $sync < $oldestSync) {
                $oldestSync = $sync;
                $leastRecentlySynced = $room;
            }
        }

        return $leastRecentlySynced;
    }

    private function lastSyncAt(Room $room): \DateTimeInterface
    {
        $timestamps = array_map(
            static fn (?\DateTimeInterface $dt) => $dt?->getTimestamp() ?? 0,
            [$room->getLastSyncBooking(), $room->getLastSyncHomeaway(), $room->getLastSyncGoogle()]
        );

        return (new \DateTimeImmutable())->setTimestamp(max($timestamps));
    }
}
