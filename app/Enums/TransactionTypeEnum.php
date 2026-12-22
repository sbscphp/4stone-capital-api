<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

enum TransactionTypeEnum: string
{
    use HasEnumHelpers;

    case DEPOSIT = 'deposit';
    case WITHDRAWAL = 'withdrawal';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * Prefix of the platform reference, e.g. DEP_01JF... — readable in support tickets and statements.
     */
    public function referencePrefix(): string
    {
        return match ($this) {
            self::DEPOSIT => 'DEP',
            self::WITHDRAWAL => 'WDR',
        };
    }
}
