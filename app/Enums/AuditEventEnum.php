<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

/**
 * Every event written to the audit log. Add a case for each new audited action.
 */
enum AuditEventEnum: string
{
    use HasEnumHelpers;

    case PAYMENT_INITIALIZED = 'payment.initialized';
    case PAYMENT_INITIALIZATION_FAILED = 'payment.initialization_failed';
    case PAYMENT_VERIFIED = 'payment.verified';
    case PAYMENT_COMPLETED = 'payment.completed';
    case PAYMENT_FAILED = 'payment.failed';
    case PAYMENT_AMOUNT_MISMATCH = 'payment.amount_mismatch';
    case PAYMENT_WEBHOOK_RECEIVED = 'payment.webhook_received';
    case PAYMENT_WEBHOOK_REJECTED = 'payment.webhook_rejected';

    public function label(): string
    {
        return str($this->value)->replace(['.', '_'], ' ')->ucfirst()->toString();
    }
}
