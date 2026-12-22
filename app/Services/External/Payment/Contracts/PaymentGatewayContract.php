<?php

namespace App\Services\External\Payment\Contracts;

use App\Enums\PaymentGatewayEnum;
use App\Exceptions\InvalidWebhookSignatureException;
use App\Exceptions\PaymentGatewayException;
use App\Services\External\Payment\Data\BankData;
use App\Services\External\Payment\Data\InitializedPaymentData;
use App\Services\External\Payment\Data\InitializePaymentData;
use App\Services\External\Payment\Data\ResolvedAccountData;
use App\Services\External\Payment\Data\VerifiedPaymentData;
use App\Services\External\Payment\Data\WebhookEventData;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * What every payment gateway adapter provides. Callers only ever see these DTOs: amounts are
 * kobo and statuses are TransactionStatusEnum, whatever the gateway's own format is.
 */
interface PaymentGatewayContract
{
    public function gateway(): PaymentGatewayEnum;

    /**
     * Start a checkout. The transaction reference doubles as the idempotency key.
     *
     * @throws PaymentGatewayException
     */
    public function initialize(InitializePaymentData $data): InitializedPaymentData;

    /**
     * Ask the gateway for the authoritative state of a payment. Never settle on a webhook or
     * redirect alone; settle on this.
     *
     * @param  string  $gatewayReference  the reference stored on the transaction at initialize
     *
     * @throws PaymentGatewayException
     */
    public function verify(string $gatewayReference): VerifiedPaymentData;

    /**
     * Check the webhook's signature against the raw body, then normalise the event.
     *
     * @throws InvalidWebhookSignatureException
     */
    public function parseWebhook(Request $request): WebhookEventData;

    /**
     * @return Collection<int, BankData>
     *
     * @throws PaymentGatewayException
     */
    public function banks(): Collection;

    /**
     * @throws PaymentGatewayException
     */
    public function resolveAccount(string $accountNumber, string $bankCode): ResolvedAccountData;
}
