<?php

namespace App\Security;

use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Core\User\UserProviderInterface;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Authentifiziert Admin-Benutzer über das BEARER-Cookie (Access-Token).
 *
 * Der Browser setzt das Cookie beim Login; zusätzlich wird der
 * Authorization-Header ("Bearer <token>") akzeptiert, damit API-Clients
 * den Token auch ohne Cookie nutzen können.
 */
class JwtTokenAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    private const ACCESS_TOKEN_COOKIE = 'BEARER';

    public function __construct(
        private readonly JWTTokenManagerInterface $jwtManager,
        private readonly UserProviderInterface $userProvider
    ) {}

    public function supports(Request $request): ?bool
    {
        if ($request->isMethod('POST') && '/api/register' === $request->getPathInfo()) {
            return false;
        }

        if ($request->headers->has('Authorization')
            && str_starts_with((string) $request->headers->get('Authorization'), 'Bearer ')) {
            return true;
        }

        return $request->cookies->has(self::ACCESS_TOKEN_COOKIE)
            && !empty($request->cookies->get(self::ACCESS_TOKEN_COOKIE));
    }

    public function authenticate(Request $request): Passport
    {
        $authorization = $request->headers->get('Authorization');
        if (is_string($authorization) && str_starts_with($authorization, 'Bearer ')) {
            $token = trim(substr($authorization, 7));
        } else {
            $token = (string) $request->cookies->get(self::ACCESS_TOKEN_COOKIE);
        }

        if ($token === '') {
            throw new CustomUserMessageAuthenticationException('Access-Token fehlt. Authentifizierung fehlgeschlagen.');
        }

        try {
            $payload = $this->jwtManager->parse($token);

            if (!isset($payload['username'])) {
                throw new CustomUserMessageAuthenticationException('Ungültiger Token: Benutzername fehlt.');
            }

            return new SelfValidatingPassport(
                new UserBadge($payload['username'], function ($userIdentifier) {
                    return $this->userProvider->loadUserByIdentifier($userIdentifier);
                })
            );
        } catch (\Exception $e) {
            // Fängt alle JWT-bezogenen Fehler ab (ungültige Signatur, abgelaufener Token).
            throw new CustomUserMessageAuthenticationException('Ungültiger oder abgelaufener Token.');
        }
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new JsonResponse([
            'error' => 'AUTHENTICATION_FAILED',
            'message' => $exception->getMessage(),
        ], Response::HTTP_UNAUTHORIZED);
    }

    /**
     * Einstiegspunkt für geschützte Endpunkte: liefert die erwartete 401-Antwort,
     * wenn der Request keinen (gültigen) Access-Token enthält.
     */
    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return new JsonResponse([
            'error' => 'AUTHENTICATION_REQUIRED',
            'message' => 'Es wurde kein gültiges Autorisierungs-Cookie (BEARER) gefunden.',
        ], Response::HTTP_UNAUTHORIZED);
    }
}
