<?php

namespace App\Http\Resources\Calculator;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What a calculator of CalculatorService returned, never without the disclaimer.
 *
 * @property array<string, mixed> $resource
 */
class CalculationResource extends JsonResource
{
    /**
     * @param  array<string, mixed>  $calculation
     */
    public function __construct(array $calculation, private readonly string $disclaimer)
    {
        parent::__construct($calculation);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'currency' => config('calculators.currency'),
            ...$this->resource,
            'disclaimer' => $this->disclaimer,
        ];
    }
}
