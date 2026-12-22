<?php

use App\Enums\PaymentEventTypeEnum;
use App\Enums\PaymentGatewayEnum;
use App\Enums\TransactionStatusEnum;
use App\Exceptions\InvalidWebhookSignatureException;
use App\Exceptions\PaymentGatewayException;
use App\Services\External\Payment\Adapters\AlajePayAdapter;
use App\Services\External\Payment\Adapters\FlutterwaveAdapter;
use App\Services\External\Payment\Adapters\PaystackAdapter;
use App\Services\External\Payment\Data\InitializePaymentData;
use App\Services\External\Payment\Factory\PaymentGatewayFactory;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Http::preventStrayRequests();
    Sleep::fake();

    config([
        'services.payment.gateways.alajepay' => ['url' => 'https://alaje.test/api/v1', 'secret_key' => 'sk_test_alaje', 'webhook_secret' => 'whsec_alaje'],
        'services.payment.gateways.paystack' => ['url' => 'https://paystack.test', 'secret_key' => 'sk_test_paystack'],
        'services.payment.gateways.flutterwave' => ['url' => 'https://flutterwave.test/v3', 'secret_key' => 'FLWSECK_TEST', 'webhook_hash' => 'flw-hash'],
    ]);
});

function paymentRequest(): InitializePaymentData
{
    return new InitializePaymentData(
        reference: 'DEP_01JTEST',
        amount: 150050,
        currency: 'NGN',
        email: 'investor@example.com',
        name: 'Ada Investor',
        callbackUrl: 'https://app.test/payments/callback',
    );
}

function webhookRequest(array $payload, array $headers): Request
{
    $request = Request::create('/', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($payload));
    $request->headers->add($headers);

    return $request;
}

it('defaults to alajepay outside production and resolves adapters from the container', function () {
    $factory = app(PaymentGatewayFactory::class);

    expect($factory->default())->toBe(PaymentGatewayEnum::ALAJEPAY)
        ->and($factory->make())->toBeInstanceOf(AlajePayAdapter::class)
        ->and($factory->make(PaymentGatewayEnum::PAYSTACK))->toBeInstanceOf(PaystackAdapter::class)
        ->and($factory->make(PaymentGatewayEnum::FLUTTERWAVE))->toBeInstanceOf(FlutterwaveAdapter::class);
});

it('initializes an alajepay payment with the reference as idempotency key', function () {
    Http::fake(['alaje.test/*' => Http::response(['status' => true, 'data' => ['reference' => 'ALJ_123', 'checkout_url' => 'https://pay.alaje.test/ALJ_123']])]);

    $result = app(AlajePayAdapter::class)->initialize(paymentRequest());

    expect($result->gatewayReference)->toBe('ALJ_123')
        ->and($result->checkoutUrl)->toBe('https://pay.alaje.test/ALJ_123');

    Http::assertSent(fn (ClientRequest $request) => $request->url() === 'https://alaje.test/api/v1/transactions/initialize'
        && $request->hasHeader('Authorization', 'Bearer sk_test_alaje')
        && $request->hasHeader('Idempotency-Key', 'DEP_01JTEST')
        && $request['amount'] === 150050);
});

it('initializes paystack with our reference and does not retry the write on a server error', function () {
    Http::fake(['paystack.test/*' => Http::response(['status' => false, 'message' => 'Down'], 500)]);

    expect(fn () => app(PaystackAdapter::class)->initialize(paymentRequest()))
        ->toThrow(PaymentGatewayException::class);

    Http::assertSentCount(1);
});

it('retries a read on a transient server error', function () {
    Http::fake(['paystack.test/*' => Http::sequence()
        ->push([], 503)
        ->push(['status' => true, 'data' => ['reference' => 'DEP_01JTEST', 'status' => 'success', 'amount' => 150050, 'currency' => 'NGN', 'channel' => 'card']])]);

    $result = app(PaystackAdapter::class)->verify('DEP_01JTEST');

    expect($result->status)->toBe(TransactionStatusEnum::COMPLETED)
        ->and($result->amount)->toBe(150050);

    Http::assertSentCount(2);
});

it('converts flutterwave naira amounts to and from kobo', function () {
    Http::fake([
        'flutterwave.test/v3/payments' => Http::response(['status' => 'success', 'data' => ['link' => 'https://checkout.flutterwave.test/abc']]),
        'flutterwave.test/v3/transactions/*' => Http::response(['status' => 'success', 'data' => ['tx_ref' => 'DEP_01JTEST', 'status' => 'successful', 'amount' => 1500.5, 'currency' => 'NGN']]),
    ]);

    $adapter = app(FlutterwaveAdapter::class);
    $adapter->initialize(paymentRequest());

    expect($adapter->verify('DEP_01JTEST')->amount)->toBe(150050);

    Http::assertSent(fn (ClientRequest $request) => str_ends_with($request->url(), '/payments') && $request['amount'] === '1500.50');
});

it('treats a 2xx response with status false as a gateway failure', function () {
    Http::fake(['alaje.test/*' => Http::response(['status' => false, 'message' => 'Invalid key'])]);

    app(AlajePayAdapter::class)->verify('ALJ_123');
})->throws(PaymentGatewayException::class);

it('verifies webhook signatures and normalises the event', function (string $adapter, array $payload, Closure $headers, PaymentEventTypeEnum $type, string $reference) {
    $body = json_encode($payload);

    $event = app($adapter)->parseWebhook(webhookRequest($payload, $headers($body)));

    expect($event->type)->toBe($type)->and($event->reference)->toBe($reference);
})->with([
    'alajepay' => [
        AlajePayAdapter::class,
        ['event' => 'payment.successful', 'data' => ['reference' => 'ALJ_123']],
        fn (string $body) => ['X-Alaje-Signature' => 'sha256='.hash_hmac('sha256', $body, 'whsec_alaje')],
        PaymentEventTypeEnum::PAYMENT_SUCCEEDED,
        'ALJ_123',
    ],
    'paystack' => [
        PaystackAdapter::class,
        ['event' => 'charge.success', 'data' => ['reference' => 'DEP_1']],
        fn (string $body) => ['x-paystack-signature' => hash_hmac('sha512', $body, 'sk_test_paystack')],
        PaymentEventTypeEnum::PAYMENT_SUCCEEDED,
        'DEP_1',
    ],
    'flutterwave' => [
        FlutterwaveAdapter::class,
        ['event' => 'charge.completed', 'data' => ['tx_ref' => 'DEP_2', 'status' => 'failed']],
        fn () => ['verif-hash' => 'flw-hash'],
        PaymentEventTypeEnum::PAYMENT_FAILED,
        'DEP_2',
    ],
]);

it('rejects webhooks with a missing or wrong signature', function (string $adapter, array $headers) {
    app($adapter)->parseWebhook(webhookRequest(['event' => 'charge.success'], $headers));
})->with([
    'alajepay wrong' => [AlajePayAdapter::class, ['X-Alaje-Signature' => 'sha256=bad']],
    'paystack missing' => [PaystackAdapter::class, []],
    'flutterwave wrong' => [FlutterwaveAdapter::class, ['verif-hash' => 'nope']],
])->throws(InvalidWebhookSignatureException::class);
