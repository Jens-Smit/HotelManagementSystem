<?php
namespace App\EventListener;

use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeadersListener implements EventSubscriberInterface
{
    private string $appEnv;

    public function __construct(string $appEnv)
    {
        $this->appEnv = $appEnv;
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'onKernelResponse'];
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();

        // 1) HTTPS-Redirect nur in prod und nur wenn nicht secure
        if ('prod' === $this->appEnv && !$request->isSecure()) {
            $url = 'https://' . $request->getHost() . $request->getRequestUri();
            $event->setResponse(new RedirectResponse($url, Response::HTTP_MOVED_PERMANENTLY));
            return;
        }

        // 2) Header nur auf der eigentlichen Response setzen
        $response = $event->getResponse();

        // HSTS nur setzen, wenn die aktuelle Verbindung HTTPS ist
        if ($request->isSecure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains; preload'
            );
        }

        $baseCsp = "default-src 'none'; " .
           "img-src 'self' data: https:; " .
           "connect-src 'self'; " .
           "media-src 'self'; " .
           "frame-ancestors 'none'; " .
           "base-uri 'self'; " .
           "form-action 'self'; ";

        $path = $request->getPathInfo();

        $websitePaths = ['/', '/login', '/register', '/reset-password', '/admin', '/admin/hilfe', '/guest/reservation'];

        if (str_starts_with($path, '/api/doc')) {
            // Erlaube unsafe-inline NUR für die Doku
            $csp = $baseCsp .
                "font-src 'self'; " .
                "script-src 'self' 'unsafe-inline'; " .
                "style-src 'self' 'unsafe-inline'; ";
        } elseif (\in_array($path, $websitePaths, true)) {
            // Website pages use Google Fonts, inline scripts, an inline import map
            // and the OpenStreetMap map excerpt on the arrival section.
            $csp = $baseCsp .
                "font-src 'self' https://fonts.gstatic.com; " .
                "script-src 'self' 'unsafe-inline'; " .
                "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; " .
                "frame-src https://www.openstreetmap.org; ";
        } else {
            // Strenge Regeln für den Rest der App (API etc.)
            $csp = $baseCsp .
                "font-src 'self'; " .
                "script-src 'self'; " .
                "style-src 'self'; ";
        }

        $response->headers->set('Content-Security-Policy', $csp);

        // Weitere Sicherheitsheader
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-XSS-Protection', '1; mode=block');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set(
            'Permissions-Policy',
            'geolocation=(), microphone=(), camera=(), payment=(), usb=(), magnetometer=(), gyroscope=(), accelerometer=()'
        );

        // Remove server-identifying headers
        $response->headers->remove('Server');
        $response->headers->remove('X-Powered-By');

        $event->setResponse($response);
    }
}