<?php

declare(strict_types=1);

namespace LeviLabs\LaravelAsiapay\Support;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Optional debug logging for every AsiaPay call. Off unless
 * ASIAPAY_LOG_CHANNEL (config asiapay.logging.channel) names a log channel.
 * Never logs the access token, app secret or private key.
 */
final class AsiapayLog
{
    /**
     * @param  array<string, mixed>  $context
     */
    public static function debug(string $message, array $context = []): void
    {
        self::write('debug', $message, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public static function warning(string $message, array $context = []): void
    {
        self::write('warning', $message, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private static function write(string $level, string $message, array $context): void
    {
        $channel = config('asiapay.logging.channel');
        if (! is_string($channel) || $channel === '') {
            return;
        }

        try {
            Log::channel($channel)->{$level}('[AsiaPay] '.$message, $context);
        } catch (Throwable) {
            // Logging must never break a payment.
        }
    }
}
