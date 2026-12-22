<?php

namespace App\Services\Transaction;

use App\Enums\AuditEventEnum;
use App\Enums\PaymentGatewayEnum;
use App\Exceptions\InvalidWebhookSignatureException;
use App\Jobs\ProcessPaymentEventJob;
use App\Models\PaymentEvent;
use App\Models\Transaction;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use App\Services\External\Payment\Factory\PaymentGatewayFactory;
use Illuminate\Http\Request;

/**
 * Inbound payment webhooks: verify, store once, queue. Processing only asks the gateway for the
 * transaction's real state (TransactionService::verify); the webhook body is never trusted alone.
 */
class PaymentEventService extends BaseService
{
    public function __construct(
        private readonly PaymentGatewayFactory $gateways,
        private readonly TransactionService $transactionService,
        private readonly AuditLogService $auditLog,
    ) {}

    /**
     * @throws InvalidWebhookSignatureException
     */
    public function receive(PaymentGatewayEnum $gateway, Request $request): PaymentEvent
    {
        try {
            $data = $this->gateways->make($gateway)->parseWebhook($request);
        } catch (InvalidWebhookSignatureException $exception) {
            $this->auditLog->record(AuditEventEnum::PAYMENT_WEBHOOK_REJECTED, metadata: ['gateway' => $gateway->value]);

            throw $exception;
        }

        return $this->transaction(function () use ($gateway, $request, $data): PaymentEvent {
            $event = PaymentEvent::query()->createOrFirst(
                ['gateway' => $gateway, 'payload_hash' => hash('sha256', $request->getContent())],
                ['event' => $data->event, 'type' => $data->type, 'reference' => $data->reference, 'payload' => $data->payload],
            );

            if (! $event->wasRecentlyCreated) {
                return $event;
            }

            $this->auditLog->record(AuditEventEnum::PAYMENT_WEBHOOK_RECEIVED, $event, metadata: [
                'gateway' => $gateway->value,
                'event' => $data->event,
                'reference' => $data->reference,
            ]);

            if ($data->type->isActionable()) {
                ProcessPaymentEventJob::dispatch($event)->afterCommit();
            } else {
                $event->update(['processed_at' => now()]);
            }

            return $event;
        });
    }

    public function process(PaymentEvent $event): void
    {
        $transaction = Transaction::query()
            ->where('gateway', $event->gateway)
            ->where('gateway_reference', $event->reference)
            ->first();

        if ($transaction !== null) {
            $this->transactionService->verify($transaction, 'webhook');
        }

        $event->update([
            'processed_at' => now(),
            'processing_error' => $transaction === null ? 'No transaction matches this reference.' : null,
        ]);
    }
}
