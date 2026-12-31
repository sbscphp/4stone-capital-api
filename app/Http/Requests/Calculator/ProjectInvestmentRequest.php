<?php

namespace App\Http\Requests\Calculator;

use App\Enums\FrequencyEnum;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `annual_rate` is a percentage: 12.5 means 12.5% a year.
 */
class ProjectInvestmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maxAmount = 'max:'.config('calculators.max_amount');

        return [
            'principal' => ['required', 'integer', 'min:0', $maxAmount],
            'annual_rate' => ['required', 'numeric', 'regex:/^\d+(\.\d{1,4})?$/D', 'max:'.config('calculators.max_annual_rate')],
            'years' => ['required', 'integer', 'min:1', 'max:'.config('calculators.max_years')],
            'compounding' => ['sometimes', 'required', Rule::enum(FrequencyEnum::class)],
            'contribution' => ['sometimes', 'required', 'integer', 'min:0', $maxAmount],
            'contribution_frequency' => ['sometimes', 'required', Rule::enum(FrequencyEnum::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['annual_rate.regex' => 'The annual rate must be a percentage from 0, with at most 4 decimals.'];
    }
}
