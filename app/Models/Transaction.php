<?php

namespace App\Models;

use App\Enums\PaymentGatewayEnum;
use App\Enums\TransactionStatusEnum;
use App\Enums\TransactionTypeEnum;
use Database\Factories\TransactionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Money moving through a payment gateway. Amounts are kobo. Status changes only through
 * TransactionService, which enforces TransactionStatusEnum::canTransitionTo().
 */
#[Fillable([
    'reference', 'customer_id', 'client_account_id', 'type', 'status', 'amount', 'amount_paid', 'fee', 'currency',
    'gateway', 'gateway_reference', 'channel', 'checkout_url', 'failure_reason', 'metadata',
    'gateway_response', 'paid_at', 'completed_at', 'last_verified_at',
])]
#[Hidden(['id', 'customer_id', 'client_account_id', 'gateway_response'])]
#[RouteKey('uuid')]
class Transaction extends Model
{
    /** @use HasFactory<TransactionFactory> */
    use HasFactory, HasUuids;

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TransactionTypeEnum::class,
            'status' => TransactionStatusEnum::class,
            'gateway' => PaymentGatewayEnum::class,
            'amount' => 'integer',
            'amount_paid' => 'integer',
            'fee' => 'integer',
            'metadata' => 'array',
            'gateway_response' => 'array',
            'paid_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_verified_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function clientAccount(): BelongsTo
    {
        return $this->belongsTo(ClientAccount::class);
    }

    public function auditLogs(): MorphMany
    {
        return $this->morphMany(AuditLog::class, 'auditable')->latest('id');
    }
}
