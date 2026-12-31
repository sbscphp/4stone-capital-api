<?php

namespace App\Http\Requests\Calculator;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * `annual_rate` is a percentage: 12.5 means 12.5% a year.
 */
class AmortizeRequest extends FormRequest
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
        return [
            'principal' => ['required', 'integer', 'min:1', 'max:'.config('calculators.max_amount')],
            'annual_rate' => ['required', 'numeric', 'regex:/^\d+(\.\d{1,4})?$/D', 'max:'.config('calculators.max_annual_rate')],
            'term_months' => ['required', 'integer', 'min:1', 'max:'.config('calculators.max_term_months')],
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
