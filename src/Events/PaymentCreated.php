<?php

declare(strict_types=1);

namespace LeviLabs\LaravelAsiapay\Events;

use Illuminate\Foundation\Events\Dispatchable;
use LeviLabs\LaravelAsiapay\Data\PaymentData;
use LeviLabs\LaravelAsiapay\Enums\TradeType;

final class PaymentCreated
{
    use Dispatchable;

    public function __construct(
        public readonly PaymentData $payment,
        public readonly string $merchant,
        public readonly float $amount,
        public readonly string $title,
        public readonly ?TradeType $tradeType = null,
        public readonly ?string $currency = null,
    ) {}
}
