<?php

namespace App\Http\Requests\ArticleCategory;

use App\Http\Requests\Concerns\ValidatesContent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creates and updates a category.
 */
class SaveArticleCategoryRequest extends FormRequest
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
        $current = $this->route('articleCategory');

        return [
            'name' => [...$presence, 'string', 'max:100', Rule::unique('article_categories', 'name')->ignore($current)],
            'slug' => [...$presence, ...$this->slugRules('article_categories', $current)],
            'position' => ['sometimes', 'required', 'integer', 'min:0', 'max:100000'],
        ];
    }
}
