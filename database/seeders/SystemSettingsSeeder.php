<?php

namespace Database\Seeders;

use App\Enums\SystemSettingEnum;
use App\Models\SystemSetting;
use App\Services\SystemSetting\SystemSettingService;
use Illuminate\Database\Seeder;

/**
 * Adds a row with the default value for every SystemSettingEnum case that has none.
 * Safe to run on every deploy: values staff have changed are kept.
 */
class SystemSettingsSeeder extends Seeder
{
    public function run(SystemSettingService $systemSettingService): void
    {
        foreach (SystemSettingEnum::cases() as $setting) {
            SystemSetting::query()->firstOrCreate(['key' => $setting->value], ['value' => $setting->default()]);
        }

        $systemSettingService->forgetCached();
    }
}
