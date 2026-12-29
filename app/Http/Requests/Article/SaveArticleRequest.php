<?php

namespace App\Http\Requests\Article;

use App\Http\Requests\Concerns\ValidatesContent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creates and updates an article.
 */
class SaveArticleRequest extends FormRequest
{
    use ValidatesContent;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * `published_at` is for back-dating older material. To publish later, schedule the version.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $presence = $this->isMethod('post') ? ['required'] : ['sometimes', 'required'];

        return [
            'slug' => [...$presence, ...$this->slugRules('articles', $this->route('article'))],
            'title' => [...$presence, 'string', 'max:255'],
            'category_id' => [...$presence, 'uuid', Rule::exists('article_categories', 'uuid')],
            'author_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'tags' => ['sometimes', 'nullable', 'array', 'list', 'max:20'],
            'tags.*' => ['required', 'string', 'max:50'],
            'published_at' => ['sometimes', 'required', 'date', 'before_or_equal:now'],
            ...$this->contentRules(),
        ];
    }
}
