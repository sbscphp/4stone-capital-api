<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

enum RiskLevelEnum: string
{
    use HasEnumHelpers;

    case LOW = 'low';
    case MODERATE = 'moderate';
    case HIGH = 'high';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
