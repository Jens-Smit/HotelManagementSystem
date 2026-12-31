<?php
declare(strict_types=1);

namespace App\EventSubscriber;

use App\Service\PaymentService;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Führt die Fälligkeitsprüfung für Anzahlungen ohne Cron-Job aus:
 * nach jeder HTTP-Antwort (kernel.terminate), gedrosselt auf einen Lauf
 * pro Stunde, damit reguläre Requests nicht verlangsamt werden.
 */
class PaymentProcessingSubscriber implements EventSubscriberInterface
{
    private const MIN_INTERVAL_SECONDS = 3600;

    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly LoggerInterface $logger,
        private readonly string $cacheDir,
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

        $lockFile = $this->cacheDir . '/payments-last-run';
        $now = time();
        $lastRun = @filemtime($lockFile) ?: 0;
        if ($now - $lastRun < self::MIN_INTERVAL_SECONDS) {
            return;
        }
        @touch($lockFile);

        try {
            $result = $this->paymentService->processDueDeposits();
            if ($result['reminders'] > 0 || $result['cancellations'] > 0 || $result['errors'] > 0) {
                $this->logger->info('Anzahlungen im Request-Lauf verarbeitet', $result);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Automatische Anzahlungs-Verarbeitung fehlgeschlagen', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
