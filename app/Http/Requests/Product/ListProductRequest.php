<?php

namespace App\Http\Requests\Product;

use App\Enums\ContentStatusEnum;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * The public filters, plus the ones only staff have.
 */
class ListProductRequest extends ListPublishedProductRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function filters(): array
    {
        return [...parent::filters(), 'content_status' => ['nullable', 'string', Rule::enum(ContentStatusEnum::class)]];
    }
}
