<?php

namespace App\Models\Concerns;

use App\Enums\SystemSettingEnum;
use App\Enums\UserTypeEnum;
use App\Services\SystemSetting\SystemSettingService;

/**
 * Whether signing in needs a second step. The system setting of the user type wins over the
 * account's own `is_mfa_enabled` choice, which is kept for when that setting is switched off.
 */
trait HasMfa
{
    public function isMfaAlwaysOn(): bool
    {
        return (bool) app(SystemSettingService::class)->value(SystemSettingEnum::mfaFor(UserTypeEnum::forAccount($this)));
    }

    public function requiresMfa(): bool
    {
        return $this->isMfaAlwaysOn() || $this->is_mfa_enabled;
    }
}
