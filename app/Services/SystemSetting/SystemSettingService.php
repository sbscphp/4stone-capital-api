<?php

namespace App\Services\SystemSetting;

use App\Enums\AuditEventEnum;
use App\Enums\SystemSettingEnum;
use App\Models\Admin;
use App\Models\SystemSetting;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use Illuminate\Cache\CacheManager;
use Illuminate\Support\Collection;

/**
 * Platform-wide settings. Read one with value(); a setting without a row has its enum default.
 */
class SystemSettingService extends BaseService
{
    private const CACHE_KEY = 'system_settings';

    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly CacheManager $cache,
    ) {}

    public function value(SystemSettingEnum $setting): int|bool|string
    {
        return $this->stored()[$setting->value] ?? $setting->default();
    }

    /**
     * @return Collection<int, array{setting: SystemSettingEnum, value: int|bool|string}>
     */
    public function all(): Collection
    {
        return collect(SystemSettingEnum::cases())
            ->map(fn (SystemSettingEnum $setting): array => ['setting' => $setting, 'value' => $this->value($setting)]);
    }

    /**
     * Changes only the settings present in `$values`, with one audit entry per changed setting.
     *
     * @param  array<string, mixed>  $values  Keyed by SystemSettingEnum value.
     */
    public function update(Admin $actor, array $values): void
    {
        $this->transaction(function () use ($actor, $values): void {
            foreach ($values as $key => $input) {
                $setting = SystemSettingEnum::from($key);
                $row = SystemSetting::query()->lockForUpdate()->firstOrNew(['key' => $key]);
                $old = $row->exists ? $row->value : $setting->default();
                $new = $setting->cast($input);

                if ($old === $new) {
                    continue;
                }

                $row->fill(['value' => $new])->save();
                $this->auditLogService->record(AuditEventEnum::SYSTEM_SETTING_UPDATED, $row, [$key => $old], [$key => $new], actor: $actor);
            }
        });

        $this->forgetCached();
    }

    public function forgetCached(): void
    {
        $this->cache->memo()->forget(self::CACHE_KEY);
    }

    /**
     * Memoized, because a list of accounts reads the MFA setting once per row.
     *
     * @return array<string, int|bool|string>
     */
    private function stored(): array
    {
        return $this->cache->memo()->rememberForever(self::CACHE_KEY, fn (): array => SystemSetting::query()->pluck('value', 'key')->all());
    }
}
