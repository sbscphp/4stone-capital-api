<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

/**
 * Gateway webhook events normalised to what the platform acts on. Each adapter maps its own
 * event names (charge.success, charge.completed, payment.successful…) to one of these.
 */
enum PaymentEventTypeEnum: string
{
    use HasEnumHelpers;

    case PAYMENT_SUCCEEDED = 'payment_succeeded';
    case PAYMENT_FAILED = 'payment_failed';
    case IGNORED = 'ignored';

    public function label(): string
    {
        return str($this->value)->replace('_', ' ')->ucfirst()->toString();
    }

    public function isActionable(): bool
    {
        return $this !== self::IGNORED;
    }
}
