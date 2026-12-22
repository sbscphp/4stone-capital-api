<?php

namespace App\Services\External\Payment\Data;

use App\Enums\TransactionStatusEnum;
use Carbon\CarbonImmutable;

final readonly class VerifiedPaymentData
{
    /**
     * @param  int  $amount  kobo actually paid
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $gatewayReference,
        public TransactionStatusEnum $status,
        public int $amount,
        public string $currency,
        public ?string $channel = null,
        public ?CarbonImmutable $paidAt = null,
        public ?string $failureReason = null,
        public array $raw = [],
    ) {}

    public function isSuccessful(): bool
    {
        return $this->status === TransactionStatusEnum::COMPLETED;
    }
}
