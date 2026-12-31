<?php

namespace App\Http\Requests\Media;

use App\Enums\MediaKindEnum;
use App\Http\Requests\BaseListRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class ListMediaRequest extends BaseListRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function filters(): array
    {
        return [
            'kind' => ['nullable', 'string', Rule::enum(MediaKindEnum::class)],
            'context' => ['nullable', 'string', 'max:50'],
            'is_public' => ['nullable', Rule::in(['true', 'false', '1', '0'])],
        ];
    }
}
