<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Pseudonymisierung personenbezogener Daten für Log-Kontexte (DSGVO-Datenminimierung).
 * Klartext-E-Mails, Namen oder Telefonnummern gehören nicht in Anwendungslogs.
 */
final class PiiMask
{
    public static function email(?string $email): string
    {
        if ($email === null || $email === '') {
            return '';
        }

        $email = trim($email);
        $pos = strrpos($email, '@');
        if ($pos === false || $pos === 0) {
            return '***';
        }

        $local = substr($email, 0, $pos);
        $domain = substr($email, $pos);

        $visible = mb_substr($local, 0, 1);
        $hash = substr(sha1($email), 0, 6);

        return sprintf('%s***%s', $visible, $domain) . ' [id:' . $hash . ']';
    }

    public static function name(?string $name): string
    {
        if ($name === null || trim($name) === '') {
            return '';
        }

        return mb_substr(trim($name), 0, 1) . '*** [id:' . substr(sha1($name), 0, 6) . ']';
    }

    public static function phone(?string $phone): string
    {
        if ($phone === null || trim($phone) === '') {
            return '';
        }

        return '*** [id:' . substr(sha1($phone), 0, 6) . ']';
    }

    private function __construct()
    {
    }
}
