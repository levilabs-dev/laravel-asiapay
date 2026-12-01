<?php

declare(strict_types=1);

use LeviLabs\LaravelAsiapay\Support\JwtSigner;
use LeviLabs\LaravelAsiapay\Support\OrderTitle;
use LeviLabs\LaravelAsiapay\Tests\TestCase;

it('signs and verifies an API envelope', function () {
    $privateKey = TestCase::TEST_PRIVATE_KEY;

    $envelope = [
        'biz_content' => [
            'merch_order_id' => 'ORDER-1',
            'total_amount' => '50.00',
        ],
        'method' => 'payment.preorder',
        'nonce_str' => 'abc123',
        'sign_type' => 'JWTSecret',
        'timestamp' => '1746601183',
        'version' => '1.0',
    ];

    $signed = $envelope;
    $signed['sign'] = JwtSigner::sign($envelope, $privateKey);

    expect(JwtSigner::verify($signed, $privateKey))->toBeTrue();
});

it('rejects a tampered webhook payload', function () {
    $privateKey = TestCase::TEST_PRIVATE_KEY;

    $payload = [
        'merch_order_id' => '19328238601',
        'trade_status' => 'Completed',
        'total_amount' => '1.000',
        'trans_currency' => 'IQD',
        'sign_type' => 'JWTSecret',
    ];

    $payload['sign'] = JwtSigner::sign($payload, $privateKey);
    $payload['total_amount'] = '999.000';

    expect(JwtSigner::verify($payload, $privateKey))->toBeFalse();
});

it('verifies a response signed over a flattened subset of the body', function () {
    $privateKey = TestCase::TEST_PRIVATE_KEY;

    // Shape observed on the AsiaPay testbed: the JWT claims flatten envelope
    // status fields with biz_content fields and omit redirect_url/sign_type.
    $response = [
        'result' => 'SUCCESS',
        'code' => '0',
        'msg' => 'success',
        'nonce_str' => '02c0e005e98745799668cbfabaa6b699',
        'sign_type' => 'JWTSecret',
        'biz_content' => [
            'merch_order_id' => 'OTO1',
            'prepay_id' => 'prepay-1',
            'redirect_url' => 'https://apitest.asiapay.iq:5443/payment/web/paygate?x=1',
        ],
    ];
    $response['sign'] = JwtSigner::sign([
        'msg' => 'success',
        'result' => 'SUCCESS',
        'nonce_str' => '02c0e005e98745799668cbfabaa6b699',
        'code' => '0',
        'merch_order_id' => 'OTO1',
        'prepay_id' => 'prepay-1',
    ], $privateKey);

    expect(JwtSigner::verify($response, $privateKey))->toBeTrue();

    $response['biz_content']['prepay_id'] = 'other';
    expect(JwtSigner::verify($response, $privateKey))->toBeFalse();
});

it('rejects a signature made with another key', function () {
    $payload = ['merch_order_id' => 'X', 'trade_status' => 'Completed'];
    $payload['sign'] = JwtSigner::sign($payload, 'some-other-key-that-is-long-enough-123');

    expect(JwtSigner::verify($payload, TestCase::TEST_PRIVATE_KEY))->toBeFalse();
});

it('strips characters AsiaPay forbids from order titles', function (string $input, string $expected) {
    expect(OrderTitle::sanitize($input))->toBe($expected);
})->with([
    'hash and dash' => ['One to One - trip #42', 'One to One trip 42'],
    'all forbidden' => ['~`!#$%^*()-+=|/<>?;:"[]{}\&', 'Payment'],
    'kurdish kept' => ['گەشتی ژمارە 42', 'گەشتی ژمارە 42'],
    'comma and dot kept' => ['Trip 42, Erbil.', 'Trip 42, Erbil.'],
]);
