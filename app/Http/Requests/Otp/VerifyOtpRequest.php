<?php

namespace App\Http\Requests\Otp;

use Illuminate\Contracts\Validation\ValidationRule;

class VerifyOtpRequest extends SendOtpRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'code' => ['required', 'string', 'regex:/^\d{6}$/D'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['code.*' => 'Enter the 6-digit code from your email.'];
    }
}
