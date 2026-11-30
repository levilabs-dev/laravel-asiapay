<?php

declare(strict_types=1);

use LeviLabs\LaravelAsiapay\Data\PreOrderRequest;
use LeviLabs\LaravelAsiapay\Enums\OrderStatus;
use LeviLabs\LaravelAsiapay\Enums\TradeType;
use LeviLabs\LaravelAsiapay\Facades\AsiapayPayment;

/*
 * Opt-in round trip against the real AsiaPay testbed. Skipped unless the
 * ASIAPAY_LIVE_* variables are exported, e.g.:
 *
 *   ASIAPAY_LIVE_APP_KEY=… ASIAPAY_LIVE_APP_SECRET=… ASIAPAY_LIVE_PRIVATE_KEY=… \
 *   ASIAPAY_LIVE_APP_ID=… ASIAPAY_LIVE_MERCH_CODE=… vendor/bin/pest tests/Live
 */
beforeEach(function () {
    $keys = ['APP_KEY', 'APP_SECRET', 'PRIVATE_KEY', 'APP_ID', 'MERCH_CODE'];
    $values = [];
    foreach ($keys as $key) {
        $values[$key] = getenv("ASIAPAY_LIVE_{$key}") ?: null;
    }

    if (in_array(null, $values, true)) {
        $this->markTestSkipped('ASIAPAY_LIVE_* credentials not set.');
    }

    config()->set('asiapay.merchants.default', [
        'environment' => 'sandbox',
        'base_url' => getenv('ASIAPAY_LIVE_BASE_URL') ?: 'https://apitest.asiapay.iq:5443/apiaccess',
        'app_key' => $values['APP_KEY'],
        'app_secret' => $values['APP_SECRET'],
        'private_key' => $values['PRIVATE_KEY'],
        'app_id' => $values['APP_ID'],
        'merch_code' => $values['MERCH_CODE'],
        'redirect_url' => 'https://example.com/return',
        'notify_url' => 'https://example.com/notify',
    ]);
});

it('creates and queries a real testbed order', function (TradeType $tradeType) {
    $id = 'LIVE'.time().substr(md5($tradeType->value), 0, 4);

    $payment = AsiapayPayment::createOrder(new PreOrderRequest(
        merchOrderId: $id,
        totalAmount: 1000,
        title: 'Live sandbox test',
        tradeType: $tradeType,
    ));

    expect($payment->redirectUrl)->toStartWith('http')
        ->and($payment->prepayId)->not->toBeNull();

    $status = AsiapayPayment::queryOrder($id);

    expect($status->merchOrderId)->toBe($id)
        ->and($status->orderStatus)->toBe(OrderStatus::WaitPay);
})->with([TradeType::Checkout, TradeType::CrossApp, TradeType::Pwa]);
