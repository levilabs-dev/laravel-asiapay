<?php

declare(strict_types=1);

namespace LeviLabs\LaravelAsiapay\Enums;

/**
 * order_status from payment.queryorder.
 *
 * Observed on the AsiaPay testbed: WAIT_PAY (created, not yet paid) and
 * PAY_SUCCESS (documented). Anything else maps to Unknown and is treated as
 * non-terminal, so the sync command keeps re-checking it.
 */
enum OrderStatus: string
{
    case WaitPay = 'WAIT_PAY';

    case PaySuccess = 'PAY_SUCCESS';

    case PayFail = 'PAY_FAIL';

    case PayPending = 'PAY_PENDING';

    case PayClosed = 'PAY_CLOSED';

    case Unknown = 'UNKNOWN';

    public static function fromGateway(?string $value): self
    {
        if ($value === null || $value === '') {
            return self::Unknown;
        }

        return self::tryFrom($value) ?? self::Unknown;
    }

    public function isTerminal(): bool
    {
        return match ($this) {
            self::PaySuccess, self::PayFail, self::PayClosed => true,
            default => false,
        };
    }

    public function isPending(): bool
    {
        return $this === self::WaitPay || $this === self::PayPending;
    }

    public function isSuccessful(): bool
    {
        return $this === self::PaySuccess;
    }
}
