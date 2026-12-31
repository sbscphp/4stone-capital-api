<?php

namespace App\Http\Requests\SiteBlock;

use App\Enums\ContentStatusEnum;
use App\Http\Requests\BaseListRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class ListSiteBlockRequest extends BaseListRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function filters(): array
    {
        return ['status' => ['nullable', 'string', Rule::enum(ContentStatusEnum::class)]];
    }
}
