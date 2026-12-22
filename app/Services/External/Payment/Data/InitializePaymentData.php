<?php

namespace App\Services\External\Payment\Data;

use App\Models\Transaction;

final readonly class InitializePaymentData
{
    /**
     * @param  int  $amount  kobo
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public string $reference,
        public int $amount,
        public string $currency,
        public string $email,
        public string $name,
        public ?string $phone = null,
        public ?string $callbackUrl = null,
        public array $metadata = [],
    ) {}

    public static function fromTransaction(Transaction $transaction, ?string $callbackUrl = null): self
    {
        $customer = $transaction->customer;

        return new self(
            reference: $transaction->reference,
            amount: $transaction->amount,
            currency: $transaction->currency,
            email: $customer->email,
            name: $customer->full_name,
            phone: $customer->phone,
            callbackUrl: $callbackUrl,
            metadata: ['reference' => $transaction->reference, 'type' => $transaction->type->value],
        );
    }
}
