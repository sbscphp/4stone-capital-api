<?php

namespace App\Http\Resources\Calculator;

use App\Enums\FrequencyEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What the website needs to build the calculator forms. Wraps the disclaimer.
 *
 * @property string $resource
 */
class CalculatorOptionsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'currency' => config('calculators.currency'),
            'frequencies' => FrequencyEnum::options(),
            'limits' => [
                'amount' => config('calculators.max_amount'),
                'annual_rate' => config('calculators.max_annual_rate'),
                'years' => config('calculators.max_years'),
                'term_months' => config('calculators.max_term_months'),
            ],
            'disclaimer' => $this->resource,
        ];
    }
}
