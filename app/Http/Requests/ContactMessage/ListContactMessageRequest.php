<?php

namespace App\Http\Requests\ContactMessage;

use App\Http\Requests\BaseListRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Also the filters of the export.
 */
class ListContactMessageRequest extends BaseListRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function filters(): array
    {
        return ['is_handled' => ['nullable', Rule::in(['true', 'false', '1', '0'])]];
    }
}
