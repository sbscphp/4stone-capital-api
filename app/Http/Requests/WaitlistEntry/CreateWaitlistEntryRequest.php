<?php

namespace App\Http\Requests\WaitlistEntry;

use App\Http\Requests\Concerns\GuardsPublicForm;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateWaitlistEntryRequest extends FormRequest
{
    use GuardsPublicForm;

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
            'product_id' => ['required', 'uuid', Rule::exists('products', 'uuid')->whereNotNull('published_version_id')->withoutTrashed()],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'regex:/^\+?\d{7,15}$/D'],
            'country' => ['nullable', 'string', 'regex:/^[A-Z]{2}$/D'],
            ...$this->guardRules(),
        ];
    }
}
