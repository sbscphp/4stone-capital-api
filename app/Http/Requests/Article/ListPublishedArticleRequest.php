<?php

namespace App\Http\Requests\Article;

use App\Http\Requests\BaseListRequest;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Filters of the public research hub. An unknown category or tag simply finds nothing.
 */
class ListPublishedArticleRequest extends BaseListRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function filters(): array
    {
        return [
            'category' => ['nullable', 'string', 'max:150'],
            'tag' => ['nullable', 'string', 'max:50'],
        ];
    }
}
