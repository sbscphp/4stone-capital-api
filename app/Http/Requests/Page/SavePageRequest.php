<?php

namespace App\Http\Requests\Page;

use App\Http\Requests\Concerns\ValidatesContent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Creates and updates a page.
 */
class SavePageRequest extends FormRequest
{
    use ValidatesContent;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $presence = $this->isMethod('post') ? ['required'] : ['sometimes', 'required'];

        return [
            'slug' => [...$presence, ...$this->slugRules('pages', $this->route('page'))],
            'title' => [...$presence, 'string', 'max:255'],
            ...$this->contentRules(),
        ];
    }
}
