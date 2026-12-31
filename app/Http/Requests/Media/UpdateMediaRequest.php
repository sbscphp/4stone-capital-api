<?php

namespace App\Http\Requests\Media;

use App\Http\Requests\Media\Concerns\DescribesMedia;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Not `is_public`: public and private files are stored differently, so upload the file again.
 */
class UpdateMediaRequest extends FormRequest
{
    use DescribesMedia;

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
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'alt_text' => ['sometimes', 'nullable', 'string', 'max:255'],
            'context' => ['sometimes', 'nullable', ...$this->contextRules()],
        ];
    }
}
