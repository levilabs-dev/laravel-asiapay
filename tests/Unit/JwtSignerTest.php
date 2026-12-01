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

    // A critical signed field that disagrees with the body is rejected.
    $response['biz_content']['merch_order_id'] = 'OTO2';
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

it('accepts a paid response whose signed fields are formatted differently from the body', function () {
    $privateKey = TestCase::TEST_PRIVATE_KEY;

    $response = [
        'result' => 'SUCCESS',
        'code' => '0',
        'msg' => 'success',
        'nonce_str' => 'n1',
        'sign_type' => 'JWTSecret',
        'biz_content' => [
            'merch_order_id' => 'OTA0000002012AB',
            'order_status' => 'PAY_SUCCESS',
            'trans_currency' => 'IQD',
            'total_amount' => '2000.000',
            'trans_id' => '0377830000000660613',
            'trans_time' => '2026-12-01 13:40:00',
            'payment_order_id' => '120011075616500500001001',
        ],
    ];
    $response['sign'] = JwtSigner::sign([
        'msg' => 'success',
        'result' => 'SUCCESS',
        'code' => '0',
        'nonce_str' => 'n1',
        'merch_order_id' => 'OTA0000002012AB',
        'order_status' => 'PAY_SUCCESS',
        'trans_currency' => 'IQD',
        'total_amount' => 2000,                 // number vs "2000.000"
        'trans_time' => 1796049600000,          // epoch ms vs "Y-m-d H:i:s"
        'payer_msisdn' => '9647700000000',      // signed but not in the body
    ], $privateKey);

    $report = JwtSigner::inspect($response, $privateKey);

    expect($report['valid'])->toBeTrue()
        ->and($report['other_mismatches'])->toHaveKey('trans_time')
        ->and($report['missing_from_body'])->toBe(['payer_msisdn']);
});

it('rejects a response whose signed order_status differs from the body', function () {
    $privateKey = TestCase::TEST_PRIVATE_KEY;

    $response = ['result' => 'SUCCESS', 'code' => '0', 'biz_content' => ['merch_order_id' => 'X', 'order_status' => 'PAY_SUCCESS']];
    $response['sign'] = JwtSigner::sign(['merch_order_id' => 'X', 'order_status' => 'WAIT_PAY'], $privateKey);

    $report = JwtSigner::inspect($response, $privateKey);

    expect($report['valid'])->toBeFalse()
        ->and($report['critical_mismatches'])->toHaveKey('order_status');
});

it('checks refund fields inside the map-string biz_content claim AsiaPay signs', function () {
    $privateKey = TestCase::TEST_PRIVATE_KEY;

    // Shape of the real testbed refund response (order 22, 2026-12-01).
    $response = [
        'result' => 'SUCCESS', 'code' => '0', 'msg' => 'success', 'nonce_str' => 'n1', 'sign_type' => 'JWTSecret',
        'biz_content' => [
            'merch_code' => 'MC0200',
            'merch_order_id' => 'OTA00000022FFPR',
            'trans_order_id' => '20701108C117420600001002',
            'refund_order_id' => '20701008C117441100001002',
            'refund_amount' => '3000.000',
            'refund_currency' => 'IQD',
            'refund_status' => 'REFUND_SUCCESS',
            'refund_time' => '2026-12-01 17:44:13',
        ],
    ];
    $map = '{merch_order_id=OTA00000022FFPR, merch_code=MC0200, trans_order_id=20701108C117420600001002, '
        .'refund_order_id=20701008C117441100001002, refund_amount=3000.000, refund_currency=IQD, '
        .'refund_status=REFUND_SUCCESS, refund_time=2026-12-01 17:44:13, business_type=BuyGoods}';
    $response['sign'] = JwtSigner::sign(['msg' => 'success', 'result' => 'SUCCESS', 'biz_content' => $map, 'nonce_str' => 'n1', 'code' => '0'], $privateKey);

    $report = JwtSigner::inspect($response, $privateKey);
    expect($report['valid'])->toBeTrue()
        ->and($report['other_mismatches'])->toBe([])
        ->and($report['missing_from_body'])->toBe(['biz_content.business_type']);

    // A body claiming success when the signed status says otherwise is rejected.
    $response['sign'] = JwtSigner::sign(['msg' => 'success', 'result' => 'SUCCESS', 'nonce_str' => 'n1', 'code' => '0',
        'biz_content' => str_replace('REFUND_SUCCESS', 'REFUND_FAIL', $map)], $privateKey);

    $report = JwtSigner::inspect($response, $privateKey);
    expect($report['valid'])->toBeFalse()
        ->and($report['critical_mismatches'])->toHaveKey('biz_content.refund_status');
});
