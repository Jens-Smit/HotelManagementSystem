<?php
declare(strict_types=1);

namespace App\EventSubscriber;

use App\Service\TokenPurgeService;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Token-Bereinigung ohne Cron-Job: einmal täglich nach einer HTTP-Antwort
 * (kernel.terminate), analog zur Anzahlungs-Verarbeitung.
 */
class TokenPurgeSubscriber implements EventSubscriberInterface
{
    private const MIN_INTERVAL_SECONDS = 86400;

    public function __construct(
        private TokenPurgeService $tokenPurgeService,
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

        $lockFile = $this->cacheDir . '/token-purge-last-run';
        $now = time();
        $lastRun = @filemtime($lockFile) ?: 0;
        if ($now - $lastRun < self::MIN_INTERVAL_SECONDS) {
            return;
        }
        @touch($lockFile);

        try {
            $result = $this->tokenPurgeService->purge();
            if ($result['guest_tokens'] > 0 || $result['invitations'] > 0) {
                $this->logger->info('Token-Bereinigung im Request-Lauf ausgeführt', $result);
            }
        } catch (\Throwable $e) {
            $this->logger->error('Automatische Token-Bereinigung fehlgeschlagen', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
