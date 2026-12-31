<?php

namespace App\Http\Requests\Article;

use App\Enums\ContentStatusEnum;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * The public filters, plus the one only staff have.
 */
class ListArticleRequest extends ListPublishedArticleRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function filters(): array
    {
        return [...parent::filters(), 'status' => ['nullable', 'string', Rule::enum(ContentStatusEnum::class)]];
    }
}
