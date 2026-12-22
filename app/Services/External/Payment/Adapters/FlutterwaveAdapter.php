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
 * Flutterwave v3 (https://developer.flutterwave.com). Amounts are in the major unit (naira), so
 * they are converted to and from kobo here with bcmath. Our reference is the `tx_ref`.
 * Webhooks: the `verif-hash` header must equal the secret hash set on the dashboard.
 */
class FlutterwaveAdapter extends AbstractPaymentGatewayAdapter
{
    public function gateway(): PaymentGatewayEnum
    {
        return PaymentGatewayEnum::FLUTTERWAVE;
    }

    public function initialize(InitializePaymentData $data): InitializedPaymentData
    {
        $response = $this->data($this->post('payments', [
            'tx_ref' => $data->reference,
            'amount' => $this->toMajorUnit($data->amount),
            'currency' => $data->currency,
            'redirect_url' => $data->callbackUrl,
            'customer' => array_filter(['email' => $data->email, 'name' => $data->name, 'phonenumber' => $data->phone]),
            'meta' => $data->metadata,
        ]));

        return new InitializedPaymentData($data->reference, $response['link'], $response);
    }

    public function verify(string $gatewayReference): VerifiedPaymentData
    {
        $data = $this->data($this->get('transactions/verify_by_reference', ['tx_ref' => $gatewayReference]));

        return new VerifiedPaymentData(
            gatewayReference: $data['tx_ref'] ?? $gatewayReference,
            status: $this->status((string) ($data['status'] ?? '')),
            amount: $this->toKobo($data['amount'] ?? 0),
            currency: strtoupper((string) ($data['currency'] ?? 'NGN')),
            channel: $data['payment_type'] ?? null,
            paidAt: $this->parseDate($data['created_at'] ?? null),
            failureReason: $data['processor_response'] ?? null,
            raw: $data,
        );
    }

    public function parseWebhook(Request $request): WebhookEventData
    {
        if (! $this->signatureMatches((string) $this->config('webhook_hash'), $request->header('verif-hash'))) {
            throw new InvalidWebhookSignatureException;
        }

        $event = (string) $request->input('event', '');

        return new WebhookEventData(
            event: $event,
            type: match ($event === 'charge.completed' ? $request->input('data.status') : null) {
                'successful' => PaymentEventTypeEnum::PAYMENT_SUCCEEDED,
                'failed' => PaymentEventTypeEnum::PAYMENT_FAILED,
                default => PaymentEventTypeEnum::IGNORED,
            },
            reference: $request->input('data.tx_ref'),
            payload: $request->all(),
        );
    }

    public function banks(): Collection
    {
        return collect($this->data($this->get('banks/NG')))
            ->map(fn (array $bank): BankData => new BankData($bank['name'], (string) $bank['code']));
    }

    public function resolveAccount(string $accountNumber, string $bankCode): ResolvedAccountData
    {
        $data = $this->data($this->post('accounts/resolve', [
            'account_number' => $accountNumber,
            'account_bank' => $bankCode,
        ], retryable: true));

        return new ResolvedAccountData($data['account_name'], $data['account_number'] ?? $accountNumber, $bankCode);
    }

    private function status(string $status): TransactionStatusEnum
    {
        return match ($status) {
            'successful' => TransactionStatusEnum::COMPLETED,
            'failed', 'cancelled' => TransactionStatusEnum::FAILED,
            default => TransactionStatusEnum::PENDING,
        };
    }
}
