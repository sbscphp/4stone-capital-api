<?php

namespace App\Http\Requests\Profile;

use App\Enums\MediaKindEnum;
use App\Models\Customer;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Partial update of the signed-in user's own details. Not the email: it is what they sign in with,
 * so a new one must be verified first. Not a customer's name either: KYC checked it at onboarding.
 */
class UpdateProfileRequest extends FormRequest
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
        $account = $this->user();

        return [
            'phone' => ['sometimes', 'required', 'string', 'regex:/^\+?\d{7,15}$/D', ...($account instanceof Customer ? [Rule::unique('customers', 'phone')->ignore($account)] : [])],
            'avatar_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('media', 'uuid')->where(fn (Builder $query) => $query
                ->where('uploader_type', $account->getMorphClass())
                ->where('uploader_id', $account->getKey())
                ->where('kind', MediaKindEnum::IMAGE->value)
                ->where('is_public', true))],
            ...($account instanceof Customer ? [
                'country' => ['sometimes', 'required', 'string', 'regex:/^[A-Z]{2}$/D'],
            ] : [
                'first_name' => ['sometimes', 'required', 'string', 'max:100'],
                'last_name' => ['sometimes', 'required', 'string', 'max:100'],
            ]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.regex' => 'Enter a valid phone number, digits only with an optional leading +.',
            'country.regex' => 'Enter a two-letter country code, e.g. NG.',
            'avatar_id.exists' => 'The photo must be a public image that you uploaded.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('country'))) {
            $this->merge(['country' => strtoupper(trim($this->input('country')))]);
        }
    }
}
