<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

/**
 * How often something repeats. Every case divides a year evenly.
 */
enum FrequencyEnum: string
{
    use HasEnumHelpers;

    case MONTHLY = 'monthly';
    case QUARTERLY = 'quarterly';
    case SEMI_ANNUALLY = 'semi_annually';
    case ANNUALLY = 'annually';

    public function label(): string
    {
        return match ($this) {
            self::MONTHLY => 'Monthly',
            self::QUARTERLY => 'Quarterly',
            self::SEMI_ANNUALLY => 'Every six months',
            self::ANNUALLY => 'Yearly',
        };
    }

    public function months(): int
    {
        return match ($this) {
            self::MONTHLY => 1,
            self::QUARTERLY => 3,
            self::SEMI_ANNUALLY => 6,
            self::ANNUALLY => 12,
        };
    }
}
