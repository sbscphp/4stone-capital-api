<?php

use App\Enums\AuditEventEnum;
use App\Enums\PaymentGatewayEnum;
use App\Enums\TransactionStatusEnum;
use App\Exceptions\PaymentGatewayException;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Transaction;
use App\Services\Transaction\TransactionService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Http::preventStrayRequests();
    Sleep::fake();

    config([
        'services.payment.default' => 'alajepay',
        'services.payment.gateways.alajepay' => ['url' => 'https://alaje.test/api/v1', 'secret_key' => 'sk_test_alaje', 'webhook_secret' => 'whsec_alaje'],
        'services.payment.gateways.paystack' => ['url' => 'https://paystack.test', 'secret_key' => 'sk_test_paystack'],
    ]);
});

function fakeAlajeVerify(string $status, int $amount, string $currency = 'NGN'): void
{
    Http::fake(['alaje.test/api/v1/transactions/verify/*' => Http::response(['status' => true, 'data' => [
        'reference' => 'ALJ_123', 'status' => $status, 'amount' => $amount, 'currency' => $currency, 'channel' => 'card', 'paid_at' => '2026-12-17T10:00:00Z',
    ]])]);
}

it('initializes a deposit on the default gateway and audits it', function () {
    Http::fake(['alaje.test/*' => Http::response(['status' => true, 'data' => ['reference' => 'ALJ_123', 'checkout_url' => 'https://pay.alaje.test/ALJ_123']])]);
    $customer = Customer::factory()->create();

    $transaction = app(TransactionService::class)->initializeDeposit($customer, ['amount' => 500000]);

    expect($transaction->status)->toBe(TransactionStatusEnum::PENDING)
        ->and($transaction->gateway)->toBe(PaymentGatewayEnum::ALAJEPAY)
        ->and($transaction->gateway_reference)->toBe('ALJ_123')
        ->and($transaction->checkout_url)->toBe('https://pay.alaje.test/ALJ_123')
        ->and($transaction->reference)->toStartWith('DEP_')
        ->and(AuditLog::query()->where('event', AuditEventEnum::PAYMENT_INITIALIZED)->where('auditable_id', $transaction->id)->exists())->toBeTrue();
});

it('marks the deposit failed and audits it when the gateway is down', function () {
    Http::fake(['alaje.test/*' => Http::response([], 500)]);
    $customer = Customer::factory()->create();

    expect(fn () => app(TransactionService::class)->initializeDeposit($customer, ['amount' => 500000]))
        ->toThrow(PaymentGatewayException::class);

    expect(Transaction::query()->sole()->status)->toBe(TransactionStatusEnum::FAILED)
        ->and(AuditLog::query()->where('event', AuditEventEnum::PAYMENT_INITIALIZATION_FAILED)->exists())->toBeTrue();
});

it('completes a transaction once the gateway confirms the full amount', function () {
    fakeAlajeVerify('successful', 500000);
    $transaction = Transaction::factory()->create(['amount' => 500000, 'gateway_reference' => 'ALJ_123']);

    $verified = app(TransactionService::class)->verify($transaction, 'webhook');

    expect($verified->status)->toBe(TransactionStatusEnum::COMPLETED)
        ->and($verified->amount_paid)->toBe(500000)
        ->and($verified->completed_at)->not->toBeNull()
        ->and(AuditLog::query()->where('event', AuditEventEnum::PAYMENT_COMPLETED)->count())->toBe(1);
});

it('holds a transaction for review when the paid amount does not match', function (int $paid, string $currency) {
    fakeAlajeVerify('successful', $paid, $currency);
    $transaction = Transaction::factory()->create(['amount' => 500000, 'gateway_reference' => 'ALJ_123']);

    $verified = app(TransactionService::class)->verify($transaction);

    expect($verified->status)->toBe(TransactionStatusEnum::PROCESSING)
        ->and($verified->amount_paid)->toBeNull()
        ->and(AuditLog::query()->where('event', AuditEventEnum::PAYMENT_AMOUNT_MISMATCH)->exists())->toBeTrue();
})->with([
    'underpaid' => [100, 'NGN'],
    'wrong currency' => [500000, 'USD'],
]);

it('marks a transaction failed when the gateway reports failure', function () {
    fakeAlajeVerify('failed', 500000);
    $transaction = Transaction::factory()->create(['amount' => 500000, 'gateway_reference' => 'ALJ_123']);

    expect(app(TransactionService::class)->verify($transaction)->status)->toBe(TransactionStatusEnum::FAILED);
});

it('does not call the gateway again for a terminal transaction', function () {
    $transaction = Transaction::factory()->completed()->create(['gateway_reference' => 'ALJ_123']);

    app(TransactionService::class)->verify($transaction);

    Http::assertNothingSent();
});

it('verifies with the gateway stored on the transaction, not the current default', function () {
    Http::fake(['paystack.test/*' => Http::response(['status' => true, 'data' => ['reference' => 'DEP_X', 'status' => 'success', 'amount' => 500000, 'currency' => 'NGN']])]);
    $transaction = Transaction::factory()->gateway(PaymentGatewayEnum::PAYSTACK)->create(['amount' => 500000, 'gateway_reference' => 'DEP_X']);

    expect(app(TransactionService::class)->verify($transaction)->status)->toBe(TransactionStatusEnum::COMPLETED);
});
