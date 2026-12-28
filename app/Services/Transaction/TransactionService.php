<?php

namespace App\Services\Transaction;

use App\Enums\AuditEventEnum;
use App\Enums\TransactionStatusEnum;
use App\Enums\TransactionTypeEnum;
use App\Exceptions\ApiException;
use App\Exceptions\PaymentGatewayException;
use App\Models\ClientAccount;
use App\Models\Customer;
use App\Models\Transaction;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use App\Services\External\Payment\Data\InitializePaymentData;
use App\Services\External\Payment\Data\VerifiedPaymentData;
use App\Services\External\Payment\Factory\PaymentGatewayFactory;
use Illuminate\Support\Str;

/**
 * Gateway-backed money movement. Rules every method keeps:
 *
 * - The gateway is chosen once (factory default) and stored on the transaction; every later call
 *   goes back to that gateway through PaymentGatewayFactory::forTransaction().
 * - Gateway calls happen outside DB transactions; state changes happen inside one, under
 *   lockForUpdate, together with their audit entry.
 * - Settlement trusts only verify(): webhooks and redirects merely trigger it. A paid amount or
 *   currency that differs from what was requested is never settled; it is held for review.
 */
class TransactionService extends BaseService
{
    public function __construct(
        private readonly PaymentGatewayFactory $gateways,
        private readonly AuditLogService $auditLog,
    ) {}

    /**
     * Create a pending deposit and get a checkout URL from the default gateway.
     *
     * @param  array{amount: int, currency?: string, callback_url?: string|null, metadata?: array<string, mixed>}  $data
     * @param  ClientAccount|null  $clientAccount  the account being funded; its co-holders see the deposit in their activity
     *
     * @throws PaymentGatewayException
     */
    public function initializeDeposit(Customer $customer, array $data, ?ClientAccount $clientAccount = null): Transaction
    {
        if ($clientAccount !== null && ! $clientAccount->hasMember($customer)) {
            throw new ApiException('You cannot fund this account.', 403);
        }

        $gateway = $this->gateways->make();
        $type = TransactionTypeEnum::DEPOSIT;

        $transaction = $this->transaction(function () use ($customer, $clientAccount, $data, $gateway, $type): Transaction {
            $transaction = $customer->transactions()->create([
                'reference' => $type->referencePrefix().'_'.Str::ulid(),
                'client_account_id' => $clientAccount?->getKey(),
                'type' => $type,
                'status' => TransactionStatusEnum::PENDING,
                'amount' => $data['amount'],
                'currency' => $data['currency'] ?? 'NGN',
                'gateway' => $gateway->gateway(),
                'metadata' => $data['metadata'] ?? null,
            ]);

            return $transaction->setRelation('customer', $customer);
        });

        try {
            $initialized = $gateway->initialize(InitializePaymentData::fromTransaction(
                $transaction,
                $data['callback_url'] ?? config('services.payment.callback_url'),
            ));
        } catch (PaymentGatewayException $exception) {
            $this->transaction(function () use ($transaction, $exception): void {
                $transaction->update([
                    'status' => TransactionStatusEnum::FAILED,
                    'failure_reason' => 'Payment could not be initialized.',
                ]);

                $this->auditLog->record(AuditEventEnum::PAYMENT_INITIALIZATION_FAILED, $transaction, metadata: [
                    'gateway' => $transaction->gateway->value,
                    'reason' => $exception->getPrevious()?->getMessage(),
                ]);
            });

            throw $exception;
        }

        return $this->transaction(function () use ($transaction, $initialized): Transaction {
            $transaction->update([
                'gateway_reference' => $initialized->gatewayReference,
                'checkout_url' => $initialized->checkoutUrl,
            ]);

            $this->auditLog->record(AuditEventEnum::PAYMENT_INITIALIZED, $transaction, newValues: [
                'reference' => $transaction->reference,
                'amount' => $transaction->amount,
                'currency' => $transaction->currency,
                'gateway' => $transaction->gateway->value,
                'gateway_reference' => $initialized->gatewayReference,
            ]);

            return $transaction;
        });
    }

    /**
     * Re-check a transaction with its own gateway and apply the result. Safe to call any number
     * of times and concurrently (webhook, redirect and reconciliation can all trigger it).
     *
     * @param  string  $source  what triggered the check, for the audit trail: webhook|callback|reconciliation|admin
     *
     * @throws PaymentGatewayException
     */
    public function verify(Transaction $transaction, string $source = 'callback'): Transaction
    {
        if ($transaction->status->isTerminal() || blank($transaction->gateway_reference)) {
            return $transaction;
        }

        $result = $this->gateways->forTransaction($transaction)->verify($transaction->gateway_reference);

        return $this->transaction(function () use ($transaction, $result, $source): Transaction {
            $locked = Transaction::query()->lockForUpdate()->findOrFail($transaction->getKey());

            if ($locked->status->isTerminal()) {
                return $locked;
            }

            $locked->fill(['last_verified_at' => now(), 'gateway_response' => $result->raw]);

            match (true) {
                $result->isSuccessful() => $this->settle($locked, $result, $source),
                $result->status === TransactionStatusEnum::FAILED => $this->fail($locked, $result, $source),
                default => $this->moveTo($locked, $result->status),
            };

            $locked->save();

            return $locked;
        });
    }

    private function settle(Transaction $transaction, VerifiedPaymentData $result, string $source): void
    {
        $context = [
            'source' => $source,
            'expected_amount' => $transaction->amount,
            'paid_amount' => $result->amount,
            'expected_currency' => $transaction->currency,
            'paid_currency' => $result->currency,
        ];

        if ($result->amount !== $transaction->amount || $result->currency !== $transaction->currency) {
            $this->moveTo($transaction, TransactionStatusEnum::PROCESSING);
            $transaction->failure_reason = 'Paid amount or currency does not match; held for review.';
            $this->auditLog->record(AuditEventEnum::PAYMENT_AMOUNT_MISMATCH, $transaction, metadata: $context);

            return;
        }

        $old = ['status' => $transaction->status->value];

        $transaction->fill([
            'status' => TransactionStatusEnum::COMPLETED,
            'amount_paid' => $result->amount,
            'channel' => $result->channel,
            'paid_at' => $result->paidAt ?? now(),
            'completed_at' => now(),
            'failure_reason' => null,
        ]);

        $this->auditLog->record(AuditEventEnum::PAYMENT_COMPLETED, $transaction, $old, ['status' => TransactionStatusEnum::COMPLETED->value], $context);
    }

    private function fail(Transaction $transaction, VerifiedPaymentData $result, string $source): void
    {
        $old = ['status' => $transaction->status->value];

        $transaction->fill([
            'status' => TransactionStatusEnum::FAILED,
            'failure_reason' => Str::limit((string) ($result->failureReason ?? 'Payment failed.'), 250),
        ]);

        $this->auditLog->record(AuditEventEnum::PAYMENT_FAILED, $transaction, $old, ['status' => TransactionStatusEnum::FAILED->value], [
            'source' => $source,
            'gateway_reason' => $result->failureReason,
        ]);
    }

    private function moveTo(Transaction $transaction, TransactionStatusEnum $status): void
    {
        if ($transaction->status !== $status && $transaction->status->canTransitionTo($status)) {
            $transaction->status = $status;
        }
    }
}
