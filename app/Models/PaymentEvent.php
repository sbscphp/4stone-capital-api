<?php

namespace App\Models;

use App\Enums\PaymentEventTypeEnum;
use App\Enums\PaymentGatewayEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A signature-verified webhook delivery, stored before processing for idempotency and replay.
 */
#[Fillable(['gateway', 'event', 'type', 'reference', 'payload_hash', 'payload', 'processed_at', 'processing_error'])]
class PaymentEvent extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gateway' => PaymentGatewayEnum::class,
            'type' => PaymentEventTypeEnum::class,
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
