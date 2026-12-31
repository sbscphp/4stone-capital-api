<?php

namespace App\Http\Requests\Product;

use App\Enums\ProductStatusEnum;
use App\Enums\ProductTypeEnum;
use App\Enums\RiskLevelEnum;
use App\Http\Requests\BaseListRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Filters of the public catalogue.
 */
class ListPublishedProductRequest extends BaseListRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function filters(): array
    {
        return [
            'type' => ['nullable', 'string', Rule::enum(ProductTypeEnum::class)],
            'risk_level' => ['nullable', 'string', Rule::enum(RiskLevelEnum::class)],
            'status' => ['nullable', 'string', Rule::enum(ProductStatusEnum::class)],
        ];
    }
}
