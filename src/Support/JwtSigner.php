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
 * plus selected biz_content fields such as merch_order_id / order_status /
 * total_amount), in its own key order. Re-signing the body and comparing
 * strings therefore never matches — instead we verify the HMAC and then
 * require every signed claim to equal the corresponding field in the body.
 *
 * @see https://www.asiapay.iq/integration
 */
final class JwtSigner
{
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
        if ($sign === '' || $privateKey === '') {
            return null;
        }

        try {
            $decoded = JWT::decode($sign, new Key($privateKey, 'HS256'));
        } catch (Throwable) {
            return null;
        }

        /** @var array<string, mixed> $claims */
        $claims = json_decode((string) json_encode($decoded), true) ?: [];

        return $claims;
    }

    /**
     * @param  array<string, mixed>  $payload  Full payload including sign.
     */
    public static function verify(array $payload, string $privateKey): bool
    {
        $sign = $payload['sign'] ?? null;

        if (! is_string($sign)) {
            return false;
        }

        $claims = self::claims($sign, $privateKey);

        if ($claims === null || $claims === []) {
            return false;
        }

        $biz = is_array($payload['biz_content'] ?? null) ? $payload['biz_content'] : [];

        foreach ($claims as $key => $claimed) {
            if ($key === 'sign') {
                return false;
            }

            if (array_key_exists($key, $payload)) {
                $actual = $payload[$key];
            } elseif (array_key_exists($key, $biz)) {
                $actual = $biz[$key];
            } else {
                return false;
            }

            if (! self::sameValue($claimed, $actual)) {
                return false;
            }
        }

        return true;
    }

    private static function sameValue(mixed $claimed, mixed $actual): bool
    {
        if (is_array($claimed) || is_array($actual)) {
            if (! is_array($claimed) || ! is_array($actual)) {
                return false;
            }

            return self::normalize($claimed) === self::normalize($actual);
        }

        if ($claimed === null || $actual === null) {
            return $claimed === $actual;
        }

        if (is_bool($claimed) || is_bool($actual)) {
            return $claimed === $actual;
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
