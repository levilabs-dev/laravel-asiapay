<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LeviLabs\LaravelAsiapay\Contracts\AsiapayPaymentServiceContract;
use LeviLabs\LaravelAsiapay\Data\PreOrderRequest;
use LeviLabs\LaravelAsiapay\Enums\OrderStatus;
use LeviLabs\LaravelAsiapay\Enums\RefundStatus;
use LeviLabs\LaravelAsiapay\Enums\TradeType;
use LeviLabs\LaravelAsiapay\Exceptions\AsiapayException;
use LeviLabs\LaravelAsiapay\Models\AsiapayPayment;
use LeviLabs\LaravelAsiapay\Models\AsiapayRefund;
use LeviLabs\LaravelAsiapay\Support\JwtSigner;
use LeviLabs\LaravelAsiapay\Tests\TestCase;

it('creates an order and persists it', function () {
    // Real Cross-App URLs carry a ~1,100 char base64 params blob.
    $redirect = 'https://apitest.asiapay.iq:5443/demo/middle_page/index.html?businessType=CrossAppPay&params='.str_repeat('eyJjaGVja091dFN0ciI6', 60);

    Http::fake([
        '*/payment/gateway/payment/v1/token' => Http::response([
            'token' => 'Bearer sandbox-token',
        ], 200),
        '*/payment/gateway/payment/v1/merchant/preOrder' => Http::response(
            test()->signedApiEnvelope([
                'merch_order_id' => 'ORDER-100',
                'prepay_id' => 'prepay-abc',
                'redirect_url' => $redirect,
            ]),
            200,
        ),
    ]);

    $payment = app(AsiapayPaymentServiceContract::class)->createOrder(new PreOrderRequest(
        merchOrderId: 'ORDER-100',
        totalAmount: 50.0,
        title: 'Test purchase',
    ));

    expect($payment->redirectUrl)->toBe($redirect)
        ->and($payment->merchOrderId)->toBe('ORDER-100');

    expect(AsiapayPayment::query()->where('merch_order_id', 'ORDER-100')->value('amount'))
        ->toEqual(50.0);

    expect(AsiapayPayment::query()->where('merch_order_id', 'ORDER-100')->first()->trade_type)
        ->toBe(TradeType::Checkout);
});

it('rejects a non-positive amount before sending a request', function () {
    app(AsiapayPaymentServiceContract::class)->createOrder(new PreOrderRequest(
        merchOrderId: 'ORDER-0',
        totalAmount: 0,
        title: 'Invalid',
    ));
})->throws(InvalidArgumentException::class);

it('queries order status and persists it', function () {
    Http::fake([
        '*/payment/gateway/payment/v1/token' => Http::response(['token' => 'sandbox-token'], 200),
        '*/payment/gateway/payment/v1/merchant/queryOrder' => Http::response(
            test()->signedApiEnvelope([
                'merch_order_id' => 'ORDER-200',
                'order_status' => 'PAY_SUCCESS',
                'total_amount' => '1250.000',
                'trans_currency' => 'IQD',
                'trans_id' => '0377830000000660613',
            ]),
            200,
        ),
    ]);

    $status = app(AsiapayPaymentServiceContract::class)->queryOrder('ORDER-200');

    expect($status->isSuccessful())->toBeTrue()
        ->and($status->orderStatus)->toBe(OrderStatus::PaySuccess);

    expect(AsiapayPayment::query()->where('merch_order_id', 'ORDER-200')->value('order_status'))
        ->toBe(OrderStatus::PaySuccess);
});

it('refunds an order and persists the refund row', function () {
    AsiapayPayment::query()->create([
        'merchant' => 'default',
        'merch_order_id' => 'ORDER-300',
        'order_status' => OrderStatus::PaySuccess,
        'amount' => 1250,
        'currency' => 'IQD',
    ]);

    Http::fake([
        '*/payment/gateway/payment/v1/token' => Http::response(['token' => 'sandbox-token'], 200),
        '*/payment/gateway/payment/v1/merchant/refund' => Http::response(
            test()->signedApiEnvelope([
                'merch_order_id' => 'ORDER-300',
                'refund_order_id' => '120010075710435500001001',
                'refund_amount' => '1250.000',
                'refund_currency' => 'IQD',
                'refund_status' => 'REFUND_SUCCESS',
            ]),
            200,
        ),
    ]);

    $refund = app(AsiapayPaymentServiceContract::class)->refund('ORDER-300', 'REF-1', 'Customer request');

    expect($refund->isSuccessful())->toBeTrue()
        ->and($refund->refundStatus)->toBe(RefundStatus::RefundSuccess);

    expect(AsiapayRefund::query()->where('refund_request_no', 'REF-1')->exists())->toBeTrue();
});

it('throws when the API returns a failure envelope', function () {
    Http::fake([
        '*/payment/gateway/payment/v1/token' => Http::response(['token' => 'sandbox-token'], 200),
        '*/payment/gateway/payment/v1/merchant/preOrder' => Http::response([
            'result' => 'FAIL',
            'code' => '1001',
            'msg' => 'Invalid signature',
        ], 200),
    ]);

    app(AsiapayPaymentServiceContract::class)->createOrder(new PreOrderRequest(
        merchOrderId: 'ORDER-FAIL',
        totalAmount: 10.0,
        title: 'Fail',
    ));
})->throws(AsiapayException::class);

it('parses a verified webhook', function () {
    $privateKey = TestCase::TEST_PRIVATE_KEY;

    $payload = [
        'merch_order_id' => 'ORDER-WH',
        'trade_status' => 'Completed',
        'total_amount' => '10.000',
        'trans_currency' => 'IQD',
        'sign_type' => 'JWTSecret',
    ];
    $payload['sign'] = JwtSigner::sign($payload, $privateKey);

    $notification = app(AsiapayPaymentServiceContract::class)->parseWebhook($payload);

    expect($notification->isSuccessful())->toBeTrue();

    expect(AsiapayPayment::query()->where('merch_order_id', 'ORDER-WH')->value('trade_status'))
        ->not->toBeNull();
});

it('maps WAIT_PAY to a pending, non-terminal status', function () {
    Http::fake([
        '*/payment/gateway/payment/v1/token' => Http::response(['token' => 'Bearer sandbox-token'], 200),
        '*/payment/gateway/payment/v1/merchant/queryOrder' => Http::response(
            test()->signedApiEnvelope([
                'merch_order_id' => 'ORDER-WAIT',
                'order_status' => 'WAIT_PAY',
                'payment_order_id' => null,
                'trans_time' => null,
                'trans_currency' => 'IQD',
                'total_amount' => '1000.000',
            ]),
            200,
        ),
    ]);

    $status = app(AsiapayPaymentServiceContract::class)->queryOrder('ORDER-WAIT');

    expect($status->orderStatus)->toBe(OrderStatus::WaitPay)
        ->and($status->orderStatus->isPending())->toBeTrue()
        ->and($status->orderStatus->isTerminal())->toBeFalse()
        ->and($status->isSuccessful())->toBeFalse();
});

it('rejects a response whose signed claims do not match the body', function () {
    $envelope = test()->signedApiEnvelope([
        'merch_order_id' => 'ORDER-TAMPER',
        'order_status' => 'WAIT_PAY',
        'total_amount' => '1000.000',
        'trans_currency' => 'IQD',
    ]);
    $envelope['biz_content']['order_status'] = 'PAY_SUCCESS';

    Http::fake([
        '*/payment/gateway/payment/v1/token' => Http::response(['token' => 'sandbox-token'], 200),
        '*/payment/gateway/payment/v1/merchant/queryOrder' => Http::response($envelope, 200),
    ]);

    app(AsiapayPaymentServiceContract::class)->queryOrder('ORDER-TAMPER');
})->throws(AsiapayException::class, 'signature verification failed');

it('throws on the HTTP 299 "order not found" envelope', function () {
    Http::fake([
        '*/payment/gateway/payment/v1/token' => Http::response(['token' => 'sandbox-token'], 200),
        '*/payment/gateway/payment/v1/merchant/queryOrder' => Http::response([
            'errorCode' => '60320031',
            'errorMsg' => 'The original order cannot be queried based on the order id.',
            'result' => 'FAIL',
            'code' => '60320031',
            'msg' => 'The original order cannot be queried based on the order id.',
        ], 299),
    ]);

    app(AsiapayPaymentServiceContract::class)->queryOrder('UNKNOWN');
})->throws(AsiapayException::class, '60320031');

it('logs requests, responses and signature failures to the configured channel', function () {
    config()->set('asiapay.logging.channel', 'asiapay-test');
    config()->set('logging.channels.asiapay-test', ['driver' => 'single', 'path' => storage_path('logs/asiapay-test.log')]);
    @unlink(storage_path('logs/asiapay-test.log'));

    $envelope = test()->signedApiEnvelope([
        'merch_order_id' => 'ORDER-LOG',
        'order_status' => 'WAIT_PAY',
        'total_amount' => '1000.000',
        'trans_currency' => 'IQD',
    ]);
    $envelope['biz_content']['order_status'] = 'PAY_SUCCESS';

    Http::fake([
        '*/payment/gateway/payment/v1/token' => Http::response(['token' => 'Bearer secret-token-value'], 200),
        '*/payment/gateway/payment/v1/merchant/queryOrder' => Http::response($envelope, 200),
    ]);

    try {
        app(AsiapayPaymentServiceContract::class)->queryOrder('ORDER-LOG');
    } catch (AsiapayException) {
    }

    $log = (string) file_get_contents(storage_path('logs/asiapay-test.log'));

    expect($log)->toContain('[AsiaPay] queryOrder request')
        ->toContain('[AsiaPay] queryOrder response')
        ->toContain('[AsiaPay] queryOrder response signature rejected')
        ->toContain('order_status')
        ->not->toContain('secret-token-value')
        ->not->toContain(TestCase::TEST_PRIVATE_KEY)
        ->not->toContain('test-app-secret');
});

it('inspects an order without failing on a bad signature', function () {
    $envelope = test()->signedApiEnvelope(['merch_order_id' => 'ORDER-INS', 'order_status' => 'WAIT_PAY']);
    $envelope['biz_content']['order_status'] = 'PAY_SUCCESS';

    Http::fake([
        '*/payment/gateway/payment/v1/token' => Http::response(['token' => 'sandbox-token'], 200),
        '*/payment/gateway/payment/v1/merchant/queryOrder' => Http::response($envelope, 200),
    ]);

    $this->artisan('asiapay:inspect', ['merch_order_id' => 'ORDER-INS'])
        ->expectsOutputToContain('critical_mismatches')
        ->assertSuccessful();
});

it('reads trans_id from the signature when AsiaPay leaves it out of the body', function () {
    // Shape of a real paid testbed response (order 20/21 on 2026-12-01).
    $envelope = [
        'result' => 'SUCCESS', 'code' => '0', 'msg' => 'success', 'nonce_str' => 'n1', 'sign_type' => 'JWTSecret',
        'biz_content' => [
            'merch_order_id' => 'OTA00000021PDAC',
            'order_status' => 'PAY_SUCCESS',
            'payment_order_id' => '20701108C116594900001001',
            'trans_time' => '2026-12-01 16:59:51',
            'trans_currency' => 'IQD',
            'total_amount' => '3000.000',
        ],
    ];
    $envelope['sign'] = JwtSigner::sign([
        'msg' => 'success', 'result' => 'SUCCESS', 'order_status' => 'PAY_SUCCESS', 'nonce_str' => 'n1', 'code' => '0',
        'trans_currency' => 'IQD', 'total_amount' => '3000.000', 'merch_order_id' => 'OTA00000021PDAC',
        'trans_id' => '04352400000001072324', 'trans_time' => '2026-12-01 16:59:51', 'payment_order_id' => '20701108C116594900001001',
    ], TestCase::TEST_PRIVATE_KEY);

    Http::fake([
        '*/payment/gateway/payment/v1/token' => Http::response(['token' => 'Bearer t'], 200),
        '*/payment/gateway/payment/v1/merchant/queryOrder' => Http::response($envelope, 200),
    ]);

    $status = app(AsiapayPaymentServiceContract::class)->queryOrder('OTA00000021PDAC');

    expect($status->isSuccessful())->toBeTrue()
        ->and($status->transId)->toBe('04352400000001072324');
});

it('treats PAY_FAILED as a final failure', function () {
    Http::fake([
        '*/payment/gateway/payment/v1/token' => Http::response(['token' => 'Bearer t'], 200),
        '*/payment/gateway/payment/v1/merchant/queryOrder' => Http::response(test()->signedApiEnvelope([
            'merch_order_id' => 'OTA00000019Y8OS',
            'order_status' => 'PAY_FAILED',
            'payment_order_id' => null,
            'total_amount' => null,
        ]), 200),
    ]);

    $status = app(AsiapayPaymentServiceContract::class)->queryOrder('OTA00000019Y8OS');

    expect($status->orderStatus)->toBe(OrderStatus::PayFailed)
        ->and($status->orderStatus->isFailed())->toBeTrue()
        ->and($status->orderStatus->isTerminal())->toBeTrue();
});

it('strips characters AsiaPay forbids from the refund reason', function () {
    Http::fake([
        '*/payment/gateway/payment/v1/token' => Http::response(['token' => 'Bearer t'], 200),
        '*/payment/gateway/payment/v1/merchant/refund' => Http::response(test()->signedApiEnvelope([
            'merch_order_id' => 'ORDER-R', 'refund_status' => 'REFUND_SUCCESS', 'refund_amount' => '1.000',
        ]), 200),
    ]);

    app(AsiapayPaymentServiceContract::class)->refund('ORDER-R', 'RF1', 'One to One - trip #21 cancelled');

    Http::assertSent(fn ($request) => str_ends_with($request->url(), 'merchant/refund')
        && $request['biz_content']['refund_reason'] === 'One to One trip 21 cancelled');
});

it('stores the currency the order was created with', function () {
    Http::fake([
        '*/token' => Http::response(['token' => 'sandbox-token']),
        '*/merchant/preOrder' => Http::response(test()->signedApiEnvelope([
            'merch_order_id' => 'ORDER-USD',
            'redirect_url' => 'https://pay.test',
        ])),
    ]);

    app(AsiapayPaymentServiceContract::class)->createOrder(new PreOrderRequest(
        merchOrderId: 'ORDER-USD',
        totalAmount: 50.0,
        title: 'Test purchase',
        currency: 'USD',
    ));

    expect(AsiapayPayment::query()->sole()->currency)->toBe('USD');
});

it('reads an amount AsiaPay sends as a number', function () {
    Http::fake([
        '*/token' => Http::response(['token' => 'sandbox-token']),
        '*/merchant/queryOrder' => Http::response(test()->signedApiEnvelope([
            'merch_order_id' => 'ORDER-NUM',
            'order_status' => 'PAY_SUCCESS',
            'total_amount' => 1250,
        ])),
    ]);

    expect(app(AsiapayPaymentServiceContract::class)->queryOrder('ORDER-NUM')->totalAmount)->toBe('1250')
        ->and(AsiapayPayment::query()->sole()->amount)->toEqual(1250);
});

it('retries order queries but never a refund', function () {
    config()->set('asiapay.http.retry_times', 3);
    config()->set('asiapay.http.retry_sleep_ms', 0);

    Http::fake([
        '*/token' => Http::response(['token' => 'sandbox-token']),
        '*/merchant/refund' => Http::response(['errorMsg' => 'Server error'], 500),
        '*/merchant/queryOrder' => Http::sequence()
            ->push(['errorMsg' => 'Server error'], 500)
            ->push(test()->signedApiEnvelope(['merch_order_id' => 'ORDER-R', 'order_status' => 'PAY_SUCCESS', 'total_amount' => '10.00'])),
    ]);

    expect(fn () => app(AsiapayPaymentServiceContract::class)->refund('ORDER-R', 'REF-1', 'Test'))->toThrow(AsiapayException::class)
        ->and(Http::recorded(fn ($request) => str_ends_with($request->url(), '/refund')))->toHaveCount(1)
        ->and(app(AsiapayPaymentServiceContract::class)->queryOrder('ORDER-R')->isSuccessful())->toBeTrue();
});
