<?php
declare(strict_types=1);

namespace App\Service;

/**
 * Validiert extern hinterlegte iCal-URLs (https-Pflicht, SSRF-Schutz).
 */
class IcalUrlValidator
{
    private const BLOCKED_HOST_PATTERNS = [
        '/^localhost$/i',
        '/^127\./',
        '/^10\./',
        '/^192\.168\./',
        '/^172\.(1[6-9]|2\d|3[01])\./',
        '/^0\./',
        '/^169\.254\./',
        '/^\[?::1\]?$/',
        '/^\[?fc00:/i',
        '/^\[?fe80:/i',
        '/\.local$/i',
        '/\.internal$/i',
    ];

    /**
     * Prüft eine iCal-URL und liefert eine deutsche Fehlermeldung oder null.
     */
    public function validate(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $url = trim($url);
        $parsed = parse_url($url);

        if ($parsed === false || !isset($parsed['scheme'], $parsed['host'])) {
            return 'Ungültige URL.';
        }

        if ($parsed['scheme'] !== 'https') {
            return 'Es sind nur HTTPS-URLs erlaubt.';
        }

        $host = $parsed['host'];

        foreach (self::BLOCKED_HOST_PATTERNS as $pattern) {
            if (preg_match($pattern, $host)) {
                return 'Interne Adressen sind nicht erlaubt.';
            }
        }

        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        if (empty($records)) {
            return 'Der Host der URL konnte nicht aufgelöst werden.';
        }

        foreach ($records as $record) {
            $ip = $record['ip'] ?? $record['ipv6'] ?? null;
            if ($ip === null || !$this->isPublicIp($ip)) {
                return 'Interne Adressen sind nicht erlaubt.';
            }
        }

        return null;
    }

    private function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        return false;
    }
}
