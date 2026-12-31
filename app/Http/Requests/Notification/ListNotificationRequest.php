<?php

namespace App\Http\Requests\Notification;

use App\Http\Requests\BaseListRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class ListNotificationRequest extends BaseListRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function filters(): array
    {
        return ['is_read' => ['nullable', Rule::in(['true', 'false', '1', '0'])]];
    }
}
