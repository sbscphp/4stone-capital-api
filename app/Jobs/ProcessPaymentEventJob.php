<?php

namespace App\Jobs;

use App\Models\PaymentEvent;
use App\Services\Transaction\PaymentEventService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Settles the transaction behind a stored webhook event by re-verifying it with the gateway.
 * Safe to retry: verification is idempotent and the event is skipped once processed.
 */
class ProcessPaymentEventJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 600, 1800];

    public function __construct(public readonly PaymentEvent $event)
    {
        $this->onQueue('payments');
    }

    public function handle(PaymentEventService $paymentEventService): void
    {
        $event = $this->event->fresh();

        if ($event === null || $event->processed_at !== null) {
            return;
        }

        $paymentEventService->process($event);
    }

    public function failed(Throwable $exception): void
    {
        $this->event->update(['processing_error' => Str::limit($exception->getMessage(), 250)]);

        Log::error('ProcessPaymentEventJob permanently failed', [
            'payment_event' => $this->event->getKey(),
            'gateway' => $this->event->gateway->value,
            'reference' => $this->event->reference,
        ]);
    }
}
