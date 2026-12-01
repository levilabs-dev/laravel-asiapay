<?php

declare(strict_types=1);

use LeviLabs\LaravelAsiapay\Data\PreOrderRequest;
use LeviLabs\LaravelAsiapay\Facades\AsiapayPayment;

beforeEach(function () {
    foreach (['APP_KEY', 'APP_SECRET', 'PRIVATE_KEY', 'APP_ID', 'MERCH_CODE'] as $key) {
        if (! getenv("ASIAPAY_LIVE_{$key}")) {
            $this->markTestSkipped('ASIAPAY_LIVE_* credentials not set.');
        }
    }

    config()->set('asiapay.merchants.default', [
        'base_url' => getenv('ASIAPAY_LIVE_BASE_URL') ?: 'https://apitest.asiapay.iq:5443/apiaccess',
        'app_key' => getenv('ASIAPAY_LIVE_APP_KEY'),
        'app_secret' => getenv('ASIAPAY_LIVE_APP_SECRET'),
        'private_key' => getenv('ASIAPAY_LIVE_PRIVATE_KEY'),
        'app_id' => getenv('ASIAPAY_LIVE_APP_ID'),
        'merch_code' => getenv('ASIAPAY_LIVE_MERCH_CODE'),
        'redirect_url' => 'https://example.com/return',
        'notify_url' => 'https://example.com/notify',
    ]);
});

it('accepts titles containing characters AsiaPay forbids', function () {
    $payment = AsiapayPayment::createOrder(new PreOrderRequest(
        merchOrderId: 'LIVET'.time(),
        totalAmount: 1000,
        title: 'One to One - trip #42 (test)',
    ));

    expect($payment->redirectUrl)->toStartWith('http');
});
