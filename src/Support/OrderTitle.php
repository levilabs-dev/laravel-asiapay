<?php

declare(strict_types=1);

namespace LeviLabs\LaravelAsiapay\Support;

/**
 * AsiaPay rejects a preOrder whose title contains any of
 * ~ ` ! # $ % ^ * ( ) - + = | / < > ? ; : " [ ] { } \ &
 * (error 49401024995 "Parameter:.title type mismatch"). Replace them with
 * spaces so callers can pass natural titles like "Trip #42 - Erbil".
 */
final class OrderTitle
{
    private const FORBIDDEN = '/[~`!#$%^*()\-+=|\/<>?;:"\[\]{}\\\\&]+/u';

    public static function sanitize(string $title, string $fallback = 'Payment'): string
    {
        $clean = (string) preg_replace(self::FORBIDDEN, ' ', $title);
        $clean = trim((string) preg_replace('/\s+/u', ' ', $clean));

        return $clean !== '' ? $clean : $fallback;
    }
}
