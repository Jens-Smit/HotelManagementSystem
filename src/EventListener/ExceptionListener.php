<?php
namespace App\EventListener;

use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Psr\Log\LoggerInterface;

class ExceptionListener implements EventSubscriberInterface
{
    private LoggerInterface $logger;
    private string $appEnv;

    public function __construct(LoggerInterface $logger, string $appEnv)
    {
        $this->logger = $logger;
        $this->appEnv = $appEnv;
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => 'onKernelException'];
    }

    /**
     * Behandelt Exceptions und verursacht keine Information Disclosure
     */
    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();
        $request = $event->getRequest();

        // Fehlende Berechtigung ist kein Serverfehler: sauberer 403 ohne Details
        if ($exception instanceof AccessDeniedHttpException) {
            $event->setResponse(new JsonResponse([
                'error' => 'Zugriff verweigert. Es werden erweiterte Berechtigungen benötigt.',
                'timestamp' => date('c'),
            ], 403));
            return;
        }

        // Fehlende Seite ist kein Serverfehler: sauberer 404 ohne Details
        if ($exception instanceof NotFoundHttpException) {
            $event->setResponse(new JsonResponse([
                'error' => 'Die angeforderte Seite wurde nicht gefunden.',
                'timestamp' => date('c'),
            ], 404));
            return;
        }

        // ✅ Log Exception (mit Details für interne Verwendung)
        $this->logger->error('Exception occurred', [
            'exception' => $exception::class,
            'message' => $exception->getMessage(),
            'path' => $request->getPathInfo(),
            'method' => $request->getMethod(),
            'ip' => $request->getClientIp(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ]);

        // Andere HTTP-Fehler (z.B. 400, 405) mit ihrem Statuscode
        // weiterreichen, ohne interne Details zu verraten
        if ($exception instanceof HttpException) {
            $event->setResponse(new JsonResponse([
                'error' => 'Ein Fehler ist aufgetreten',
                'timestamp' => date('c')
            ], $exception->getStatusCode()));
            return;
        }

        // ✅ Response: In Prod keine Details, in Dev vollständig
        if ('prod' === $this->appEnv) {
            $response = new JsonResponse([
                'error' => 'Ein Fehler ist aufgetreten',
                'timestamp' => date('c')
            ], 500);
        } else {
            // Development: Details für Debugging
            $response = new JsonResponse([
                'error' => $exception->getMessage(),
                'exception' => $exception::class,
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
                'trace' => $exception->getTraceAsString(),
                'timestamp' => date('c')
            ], 500);
        }

        $event->setResponse($response);
    }
}
