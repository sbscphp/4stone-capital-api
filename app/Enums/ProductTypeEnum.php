<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

/**
 * What kind of investment a product is. Code, not data, because holdings and subscriptions work
 * differently per kind: a fund is held in units, a mandate as a managed amount.
 */
enum ProductTypeEnum: string
{
    use HasEnumHelpers;

    case MUTUAL_FUND = 'mutual_fund';
    case DISCRETIONARY_MANDATE = 'discretionary_mandate';

    public function label(): string
    {
        return str($this->value)->replace('_', ' ')->ucfirst()->toString();
    }
}
