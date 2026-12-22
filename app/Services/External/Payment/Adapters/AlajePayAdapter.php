<?php

namespace App\Services\External\Payment\Adapters;

use App\Enums\PaymentEventTypeEnum;
use App\Enums\PaymentGatewayEnum;
use App\Enums\TransactionStatusEnum;
use App\Exceptions\InvalidWebhookSignatureException;
use App\Services\External\Payment\Data\BankData;
use App\Services\External\Payment\Data\InitializedPaymentData;
use App\Services\External\Payment\Data\InitializePaymentData;
use App\Services\External\Payment\Data\ResolvedAccountData;
use App\Services\External\Payment\Data\VerifiedPaymentData;
use App\Services\External\Payment\Data\WebhookEventData;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * AlajePay (https://docs.alajepay.com). Amounts are kobo. AlajePay issues its own transaction
 * reference, so ours travels in metadata and theirs is stored as the gateway reference.
 * Webhooks: `X-Alaje-Signature: sha256=<hex HMAC-SHA256 of the raw body with the webhook secret>`.
 */
class AlajePayAdapter extends AbstractPaymentGatewayAdapter
{
    public function gateway(): PaymentGatewayEnum
    {
        return PaymentGatewayEnum::ALAJEPAY;
    }

    protected function idempotencyHeader(): string
    {
        return 'Idempotency-Key';
    }

    public function initialize(InitializePaymentData $data): InitializedPaymentData
    {
        $response = $this->data($this->post('transactions/initialize', array_filter([
            'amount' => $data->amount,
            'currency' => $data->currency,
            'email' => $data->email,
            'callback_url' => $data->callbackUrl,
            'metadata' => $data->metadata,
        ]), idempotencyKey: $data->reference));

        return new InitializedPaymentData($response['reference'], $response['checkout_url'], $response);
    }

    public function verify(string $gatewayReference): VerifiedPaymentData
    {
        $data = $this->data($this->get('transactions/verify/'.rawurlencode($gatewayReference)));

        return new VerifiedPaymentData(
            gatewayReference: $data['reference'] ?? $gatewayReference,
            status: $this->status((string) ($data['status'] ?? '')),
            amount: (int) ($data['amount'] ?? 0),
            currency: strtoupper((string) ($data['currency'] ?? 'NGN')),
            channel: $data['channel'] ?? null,
            paidAt: $this->parseDate($data['paid_at'] ?? null),
            failureReason: $data['gateway_response'] ?? null,
            raw: $data,
        );
    }

    public function parseWebhook(Request $request): WebhookEventData
    {
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), (string) $this->config('webhook_secret'));

        if (! $this->signatureMatches($expected, $request->header('X-Alaje-Signature'))) {
            throw new InvalidWebhookSignatureException;
        }

        $event = (string) $request->input('event', $request->header('X-Alaje-Event', ''));

        return new WebhookEventData(
            event: $event,
            type: match ($event) {
                'payment.successful' => PaymentEventTypeEnum::PAYMENT_SUCCEEDED,
                'payment.failed' => PaymentEventTypeEnum::PAYMENT_FAILED,
                default => PaymentEventTypeEnum::IGNORED,
            },
            reference: $request->input('data.reference'),
            payload: $request->all(),
        );
    }

    public function banks(): Collection
    {
        return collect($this->data($this->get('banks')))
            ->map(fn (array $bank): BankData => new BankData($bank['name'], (string) $bank['code']));
    }

    public function resolveAccount(string $accountNumber, string $bankCode): ResolvedAccountData
    {
        $data = $this->data($this->post('banks/resolve', [
            'account_number' => $accountNumber,
            'bank_code' => $bankCode,
        ], retryable: true));

        return new ResolvedAccountData($data['account_name'], $data['account_number'] ?? $accountNumber, $bankCode);
    }

    private function status(string $status): TransactionStatusEnum
    {
        return match ($status) {
            'successful', 'completed' => TransactionStatusEnum::COMPLETED,
            'processing' => TransactionStatusEnum::PROCESSING,
            'failed', 'cancelled' => TransactionStatusEnum::FAILED,
            'reversed', 'refunded' => TransactionStatusEnum::REVERSED,
            default => TransactionStatusEnum::PENDING,
        };
    }
}
