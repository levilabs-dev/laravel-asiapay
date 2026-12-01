<?php

declare(strict_types=1);

namespace LeviLabs\LaravelAsiapay\Support;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Throwable;

/**
 * Signs AsiaPay API envelopes and verifies JWT signatures (HS256 + private key).
 *
 * Requests: the whole envelope (biz_content, method, nonce_str, sign_type,
 * timestamp, version) is the JWT payload, keyed with the private key as-is —
 * this matches AsiaPay's official PHP/Laravel samples byte for byte.
 *
 * Responses and webhooks: AsiaPay does NOT sign the envelope it returns.
 * The JWT claims are a flattened subset (e.g. msg, result, nonce_str, code
 * plus selected biz_content fields), in its own key order and sometimes in a
 * different format than the body (e.g. 2000 vs "2000.000"). Verification is:
 *
 *   1. the HMAC must be valid for the private key (proves AsiaPay signed it);
 *   2. every *critical* claim (order id, statuses, amounts, currency, result,
 *      code) must match the body — amounts compared as numbers;
 *   3. other claims that differ or are missing from the body are reported
 *      (see inspect()) but don't fail verification.
 *
 * @see https://www.asiapay.iq/integration
 */
final class JwtSigner
{
    /**
     * Claims that must agree with the body when AsiaPay signs them.
     */
    public const CRITICAL_CLAIMS = [
        'merch_order_id',
        'order_status',
        'trade_status',
        'refund_status',
        'total_amount',
        'refund_amount',
        'trans_currency',
        'refund_currency',
        'result',
        'code',
    ];

    private const NUMERIC_CLAIMS = ['total_amount', 'refund_amount'];

    /**
     * @param  array<string, mixed>  $payload  Envelope without a sign field.
     */
    public static function sign(array $payload, string $privateKey): string
    {
        return JWT::encode($payload, $privateKey, 'HS256');
    }

    /**
     * Decode and verify a sign value, returning its claims (null when invalid).
     *
     * @return array<string, mixed>|null
     */
    public static function claims(string $sign, string $privateKey): ?array
    {
        return self::decode($sign, $privateKey)['claims'];
    }

    /**
     * @param  array<string, mixed>  $payload  Full payload including sign.
     */
    public static function verify(array $payload, string $privateKey): bool
    {
        return self::inspect($payload, $privateKey)['valid'];
    }

    /**
     * Full verification report — what was signed and how it compares with
     * the body. Safe to log (contains no secrets).
     *
     * @param  array<string, mixed>  $payload
     * @return array{
     *     valid: bool,
     *     reason: ?string,
     *     claims: array<string, mixed>|null,
     *     critical_mismatches: array<string, array{claimed: mixed, body: mixed}>,
     *     other_mismatches: array<string, array{claimed: mixed, body: mixed}>,
     *     missing_from_body: list<string>
     * }
     */
    public static function inspect(array $payload, string $privateKey): array
    {
        $report = [
            'valid' => false,
            'reason' => null,
            'claims' => null,
            'critical_mismatches' => [],
            'other_mismatches' => [],
            'missing_from_body' => [],
        ];

        $sign = $payload['sign'] ?? null;
        if (! is_string($sign) || $sign === '') {
            $report['reason'] = 'missing sign';

            return $report;
        }

        $decoded = self::decode($sign, $privateKey);
        if ($decoded['claims'] === null) {
            $report['reason'] = 'invalid signature: '.$decoded['error'];

            return $report;
        }

        $claims = $decoded['claims'];
        $report['claims'] = $claims;

        if ($claims === []) {
            $report['reason'] = 'empty claims';

            return $report;
        }

        $biz = is_array($payload['biz_content'] ?? null) ? $payload['biz_content'] : [];

        foreach ($claims as $key => $claimed) {
            if ($key === 'sign') {
                $report['reason'] = 'sign claim inside sign';

                return $report;
            }

            if (array_key_exists($key, $payload)) {
                $actual = $payload[$key];
            } elseif (array_key_exists($key, $biz)) {
                $actual = $biz[$key];
            } else {
                $report['missing_from_body'][] = (string) $key;

                continue;
            }

            if (self::sameValue((string) $key, $claimed, $actual)) {
                continue;
            }

            $bucket = in_array($key, self::CRITICAL_CLAIMS, true) ? 'critical_mismatches' : 'other_mismatches';
            $report[$bucket][(string) $key] = ['claimed' => $claimed, 'body' => $actual];
        }

        if ($report['critical_mismatches'] !== []) {
            $report['reason'] = 'signed value differs from body: '.implode(', ', array_keys($report['critical_mismatches']));

            return $report;
        }

        $report['valid'] = true;

        return $report;
    }

    /**
     * @return array{claims: array<string, mixed>|null, error: ?string}
     */
    private static function decode(string $sign, string $privateKey): array
    {
        if ($sign === '' || $privateKey === '') {
            return ['claims' => null, 'error' => 'empty sign or key'];
        }

        try {
            $decoded = JWT::decode($sign, new Key($privateKey, 'HS256'));
        } catch (Throwable $e) {
            return ['claims' => null, 'error' => $e->getMessage()];
        }

        /** @var array<string, mixed> $claims */
        $claims = json_decode((string) json_encode($decoded), true) ?: [];

        return ['claims' => $claims, 'error' => null];
    }

    private static function sameValue(string $key, mixed $claimed, mixed $actual): bool
    {
        if (is_array($claimed) || is_array($actual)) {
            if (! is_array($claimed) || ! is_array($actual)) {
                return false;
            }

            return self::normalize($claimed) === self::normalize($actual);
        }

        if ($claimed === null || $actual === null || $claimed === '' || $actual === '') {
            return ($claimed ?? '') === ($actual ?? '');
        }

        if (is_bool($claimed) || is_bool($actual)) {
            return $claimed === $actual;
        }

        // "2000", 2000 and "2000.000" are the same amount.
        if (in_array($key, self::NUMERIC_CLAIMS, true) && is_numeric($claimed) && is_numeric($actual)) {
            return abs((float) $claimed - (float) $actual) < 0.0005;
        }

        return (string) $claimed === (string) $actual;
    }

    /**
     * @param  array<array-key, mixed>  $value
     */
    private static function normalize(array $value): string
    {
        $sort = function (array &$a) use (&$sort): void {
            ksort($a);
            foreach ($a as &$v) {
                if (is_array($v)) {
                    $sort($v);
                } elseif (is_scalar($v)) {
                    $v = (string) $v;
                }
            }
        };
        $sort($value);

        return (string) json_encode($value);
    }
}
