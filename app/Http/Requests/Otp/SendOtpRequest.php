<?php

namespace App\Http\Requests\Otp;

use App\Enums\OtpPurposeEnum;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

class SendOtpRequest extends FormRequest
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
            'purpose' => ['required', 'string', Rule::enum(OtpPurposeEnum::class)],
            ...$this->metadataRules(),
        ];
    }

    public function purpose(): OtpPurposeEnum
    {
        return OtpPurposeEnum::from($this->validated('purpose'));
    }

    /**
     * What the code is for. Sent when requesting a code and again, unchanged, when verifying it.
     *
     * @return array<string, mixed>
     */
    public function metadata(): array
    {
        return $this->validated('metadata', []);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    private function metadataRules(): array
    {
        $purpose = is_string($this->input('purpose')) ? OtpPurposeEnum::tryFrom($this->input('purpose')) : null;

        return Arr::prependKeysWith($purpose?->metadataRules() ?? [], 'metadata.');
    }
}
