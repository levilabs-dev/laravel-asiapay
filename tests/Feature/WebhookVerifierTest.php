<?php

declare(strict_types=1);

use LeviLabs\LaravelAsiapay\Contracts\AsiapayPaymentServiceContract;
use LeviLabs\LaravelAsiapay\Models\AsiapayPayment;
use LeviLabs\LaravelAsiapay\Support\JwtSigner;
use LeviLabs\LaravelAsiapay\Support\WebhookVerifier;
use LeviLabs\LaravelAsiapay\Tests\TestCase;

it('verifies a signed webhook notification', function () {
    $privateKey = TestCase::TEST_PRIVATE_KEY;

    $payload = [
        'merch_order_id' => '19328238601',
        'trade_status' => 'Completed',
        'total_amount' => '1250.000',
        'trans_currency' => 'IQD',
        'sign_type' => 'JWTSecret',
    ];

    $payload['sign'] = JwtSigner::sign($payload, $privateKey);

    expect(WebhookVerifier::verify($payload, $privateKey))->toBeTrue()
        ->and(WebhookVerifier::verifyAndMatch($payload, $privateKey, [
            'merch_order_id' => '19328238601',
            'total_amount' => '1250.000',
        ]))->toBeTrue();
});

it('rejects a webhook whose order id or status is not signed', function (array $claims) {
    // Any other JWT made with the same key, such as the one in a redirect URL.
    $payload = [
        'merch_order_id' => '19328238601',
        'trade_status' => 'Completed',
        'nonce_str' => 'abc',
        'sign' => JwtSigner::sign($claims, TestCase::TEST_PRIVATE_KEY),
    ];

    expect(WebhookVerifier::verify($payload, TestCase::TEST_PRIVATE_KEY))->toBeFalse()
        ->and(app(AsiapayPaymentServiceContract::class)->verifyWebhook($payload))->toBeFalse();
})->with([
    'nothing relevant signed' => [['nonce_str' => 'abc']],
    'only the order id signed' => [['nonce_str' => 'abc', 'merch_order_id' => '19328238601']],
]);

it('keeps the stored amount when a webhook has none', function () {
    AsiapayPayment::query()->create(['merch_order_id' => 'ORDER-900', 'amount' => 1250, 'currency' => 'IQD']);

    $payload = ['merch_order_id' => 'ORDER-900', 'trade_status' => 'Completed'];
    $payload['sign'] = JwtSigner::sign($payload, TestCase::TEST_PRIVATE_KEY);

    app(AsiapayPaymentServiceContract::class)->parseWebhook($payload);

    expect(AsiapayPayment::query()->sole()->amount)->toEqual(1250);
});
