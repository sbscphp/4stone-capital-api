<?php

namespace App\Http\Requests\Setting;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Partial update: only the settings that are sent change. Security settings also need the
     * password, so a stolen session cannot switch MFA off.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'mfa' => ['sometimes', 'array:enabled'],
            'mfa.enabled' => ['required_with:mfa', 'boolean'],
            'current_password' => ['required_with:mfa', 'string', 'max:255', 'current_password:sanctum'],
        ];
    }

    public function prepareForValidation(): void
    {
        if (filled($this->input('mfa.enabled'))) {
            $this->merge([
                'mfa.enabled' => filter_var($this->input('mfa.enabled'), FILTER_VALIDATE_BOOLEAN),
            ]);
        }
    }
}
