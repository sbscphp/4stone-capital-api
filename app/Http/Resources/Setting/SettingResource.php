<?php

namespace App\Http\Resources\Setting;

use App\Models\Admin;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * All settings and preferences of one admin or customer, one key per group.
 *
 * `mfa.enabled` is what actually happens at sign-in; when `mfa.always_on` is true the client
 * should show the switch as on and locked.
 *
 * @mixin Admin|Customer
 */
class SettingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'mfa' => [
                'enabled' => $this->requiresMfa(),
                'always_on' => $this->isMfaAlwaysOn(),
            ],
        ];
    }
}
