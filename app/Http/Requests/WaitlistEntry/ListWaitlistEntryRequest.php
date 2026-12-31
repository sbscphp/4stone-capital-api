<?php

namespace App\Http\Requests\WaitlistEntry;

use App\Http\Requests\BaseListRequest;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Also the filters of the export.
 */
class ListWaitlistEntryRequest extends BaseListRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function filters(): array
    {
        return ['product_id' => ['nullable', 'uuid']];
    }
}
