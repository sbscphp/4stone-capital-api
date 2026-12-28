<?php

namespace App\Http\Resources\SystemSetting;

use App\Enums\SystemSettingEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{setting: SystemSettingEnum, value: int|bool|string} $resource
 */
class SystemSettingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        ['setting' => $setting, 'value' => $value] = $this->resource;

        return [
            'key' => $setting->value,
            'label' => $setting->label(),
            'description' => $setting->description(),
            'type' => $setting->type(),
            'value' => $value,
            'default' => $setting->default(),
        ];
    }
}
