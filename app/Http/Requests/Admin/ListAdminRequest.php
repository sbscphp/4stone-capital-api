<?php

namespace App\Http\Requests\Admin;

use App\Enums\AccountStatusEnum;
use App\Http\Requests\BaseListRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class ListAdminRequest extends BaseListRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function filters(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::enum(AccountStatusEnum::class)],
            'role' => ['nullable', 'string', 'max:255'],
        ];
    }
}
