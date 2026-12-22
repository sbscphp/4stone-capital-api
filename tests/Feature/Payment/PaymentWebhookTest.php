<?php

use App\Enums\AuditEventEnum;
use App\Enums\TransactionStatusEnum;
use App\Jobs\ProcessPaymentEventJob;
use App\Models\AuditLog;
use App\Models\PaymentEvent;
use App\Models\Transaction;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Http::preventStrayRequests();

    config(['services.payment.gateways.alajepay' => ['url' => 'https://alaje.test/api/v1', 'secret_key' => 'sk_test_alaje', 'webhook_secret' => 'whsec_alaje']]);
});

function alajeWebhook(array $payload, ?string $signature = null): array
{
    return [route('v1.webhooks.payments', 'alajepay'), $payload, [
        'X-Alaje-Signature' => $signature ?? 'sha256='.hash_hmac('sha256', json_encode($payload), 'whsec_alaje'),
    ]];
}

it('rejects a webhook with an invalid signature and audits the attempt', function () {
    $this->postJson(...alajeWebhook(['event' => 'payment.successful'], 'sha256=forged'))
        ->assertUnauthorized()
        ->assertJson(['success' => false, 'message' => 'Invalid webhook signature.']);

    expect(PaymentEvent::query()->count())->toBe(0)
        ->and(AuditLog::query()->where('event', AuditEventEnum::PAYMENT_WEBHOOK_REJECTED)->exists())->toBeTrue();
});

it('returns 404 for an unknown gateway', function () {
    $this->postJson(route('v1.webhooks.payments', 'stripe'), [])->assertNotFound();
});

it('stores a delivery once and queues it once', function () {
    Queue::fake();
    $payload = ['event' => 'payment.successful', 'data' => ['reference' => 'ALJ_123']];

    $this->postJson(...alajeWebhook($payload))->assertOk()->assertJson(['success' => true]);
    $this->postJson(...alajeWebhook($payload))->assertOk();

    expect(PaymentEvent::query()->count())->toBe(1);
    Queue::assertPushed(ProcessPaymentEventJob::class, 1);
});

it('acknowledges events the platform does not act on without queueing them', function () {
    Queue::fake();

    $this->postJson(...alajeWebhook(['event' => 'webhook.test', 'data' => []]))->assertOk();

    expect(PaymentEvent::query()->sole()->processed_at)->not->toBeNull();
    Queue::assertNothingPushed();
});

it('settles the transaction by re-verifying with the gateway', function () {
    Http::fake(['alaje.test/*' => Http::response(['status' => true, 'data' => [
        'reference' => 'ALJ_123', 'status' => 'successful', 'amount' => 500000, 'currency' => 'NGN',
    ]])]);
    $transaction = Transaction::factory()->create(['amount' => 500000, 'gateway_reference' => 'ALJ_123']);

    // The webhook claims a different amount; only the verified amount counts.
    $this->postJson(...alajeWebhook(['event' => 'payment.successful', 'data' => ['reference' => 'ALJ_123', 'amount' => 1]]))->assertOk();

    expect($transaction->fresh()->status)->toBe(TransactionStatusEnum::COMPLETED)
        ->and(PaymentEvent::query()->sole()->processed_at)->not->toBeNull();
});

it('records events for unknown references without failing', function () {
    Http::fake();

    $this->postJson(...alajeWebhook(['event' => 'payment.successful', 'data' => ['reference' => 'ALJ_UNKNOWN']]))->assertOk();

    expect(PaymentEvent::query()->sole()->processing_error)->toBe('No transaction matches this reference.');
});
