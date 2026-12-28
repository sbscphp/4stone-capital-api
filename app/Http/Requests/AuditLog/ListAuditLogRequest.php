<?php

namespace App\Http\Requests\AuditLog;

use App\Enums\AuditEventEnum;
use App\Enums\UserTypeEnum;
use App\Http\Requests\BaseListRequest;
use App\Services\AuditLog\AuditLogService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class ListAuditLogRequest extends BaseListRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function filters(): array
    {
        return [
            'event' => ['nullable', 'string', Rule::enum(AuditEventEnum::class)],
            'actor_type' => ['nullable', 'string', Rule::in([...UserTypeEnum::values(), AuditLogService::SYSTEM_ACTOR])],
            'actor_id' => ['nullable', 'uuid'],
            'client_account_id' => ['nullable', 'uuid'],
        ];
    }
}
