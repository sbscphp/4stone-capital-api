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
 * Paystack (https://paystack.com/docs/api). Amounts are kobo and our reference is the
 * gateway reference. Paystack rejects a reused reference, which makes initialize idempotent.
 * Webhooks: `x-paystack-signature` = hex HMAC-SHA512 of the raw body with the secret key.
 */
class PaystackAdapter extends AbstractPaymentGatewayAdapter
{
    public function gateway(): PaymentGatewayEnum
    {
        return PaymentGatewayEnum::PAYSTACK;
    }

    public function initialize(InitializePaymentData $data): InitializedPaymentData
    {
        $response = $this->data($this->post('transaction/initialize', array_filter([
            'reference' => $data->reference,
            'amount' => $data->amount,
            'currency' => $data->currency,
            'email' => $data->email,
            'callback_url' => $data->callbackUrl,
            'metadata' => $data->metadata,
        ])));

        return new InitializedPaymentData($response['reference'], $response['authorization_url'], $response);
    }

    public function verify(string $gatewayReference): VerifiedPaymentData
    {
        $data = $this->data($this->get('transaction/verify/'.rawurlencode($gatewayReference)));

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
        $expected = hash_hmac('sha512', $request->getContent(), (string) $this->config('secret_key'));

        if (! $this->signatureMatches($expected, $request->header('x-paystack-signature'))) {
            throw new InvalidWebhookSignatureException;
        }

        $event = (string) $request->input('event', '');

        return new WebhookEventData(
            event: $event,
            type: $event === 'charge.success' ? PaymentEventTypeEnum::PAYMENT_SUCCEEDED : PaymentEventTypeEnum::IGNORED,
            reference: $request->input('data.reference'),
            payload: $request->all(),
        );
    }

    public function banks(): Collection
    {
        return collect($this->data($this->get('bank', ['country' => 'nigeria'])))
            ->map(fn (array $bank): BankData => new BankData($bank['name'], (string) $bank['code']));
    }

    public function resolveAccount(string $accountNumber, string $bankCode): ResolvedAccountData
    {
        $data = $this->data($this->get('bank/resolve', ['account_number' => $accountNumber, 'bank_code' => $bankCode]));

        return new ResolvedAccountData($data['account_name'], $data['account_number'] ?? $accountNumber, $bankCode);
    }

    private function status(string $status): TransactionStatusEnum
    {
        return match ($status) {
            'success' => TransactionStatusEnum::COMPLETED,
            'processing', 'ongoing', 'queued' => TransactionStatusEnum::PROCESSING,
            'failed' => TransactionStatusEnum::FAILED,
            'reversed' => TransactionStatusEnum::REVERSED,
            default => TransactionStatusEnum::PENDING,
        };
    }
}
