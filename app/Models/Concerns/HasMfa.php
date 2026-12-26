<?php

namespace App\Models\Concerns;

use App\Enums\UserTypeEnum;

/**
 * Whether signing in needs a second step. The `always_on` config of the user type wins over the
 * account's own `is_mfa_enabled` choice, which is kept for when `always_on` is switched off.
 */
trait HasMfa
{
    public function isMfaAlwaysOn(): bool
    {
        return (bool) config('auth.mfa.'.UserTypeEnum::forAccount($this)->value.'.always_on');
    }

    public function requiresMfa(): bool
    {
        return $this->isMfaAlwaysOn() || $this->is_mfa_enabled;
    }
}
