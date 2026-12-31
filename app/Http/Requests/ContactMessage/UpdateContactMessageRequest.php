<?php

namespace App\Http\Requests\ContactMessage;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * What the visitor wrote cannot be changed, only whether it has been dealt with.
 */
class UpdateContactMessageRequest extends FormRequest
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
        return ['is_handled' => ['required', 'boolean']];
    }
}
