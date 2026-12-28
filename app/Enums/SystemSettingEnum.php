<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Every platform-wide setting staff can change. To add one, add a case and a line in each method,
 * run SystemSettingsSeeder, and read it with SystemSettingService::value().
 *
 * Avoid the words Redactor masks (otp, token, pin…) in a value, or its audit entries are masked.
 */
enum SystemSettingEnum: string
{
    use HasEnumHelpers;

    case CUSTOMER_MFA_ENABLED = 'customer_mfa_enabled';
    case ADMIN_MFA_ENABLED = 'admin_mfa_enabled';

    public function label(): string
    {
        return match ($this) {
            self::CUSTOMER_MFA_ENABLED => 'Multi-factor authentication for customers',
            self::ADMIN_MFA_ENABLED => 'Multi-factor authentication for staff',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::CUSTOMER_MFA_ENABLED => 'On: every customer needs a code to sign in. Off: each customer decides in their own settings.',
            self::ADMIN_MFA_ENABLED => 'On: all staff need a code to sign in. Off: each staff member decides in their own settings.',
        };
    }

    /**
     * Seeded value, and the value in effect while there is no row.
     */
    public function default(): int|bool|string
    {
        return match ($this) {
            self::CUSTOMER_MFA_ENABLED => (bool) config('auth.mfa.customer.always_on'),
            self::ADMIN_MFA_ENABLED => (bool) config('auth.mfa.admin.always_on'),
        };
    }

    /**
     * @return array<int, ValidationRule|string>
     */
    public function rules(): array
    {
        return match ($this) {
            self::CUSTOMER_MFA_ENABLED, self::ADMIN_MFA_ENABLED => ['boolean'],
        };
    }

    /**
     * Type name for the client's form control: integer, boolean or string.
     */
    public function type(): string
    {
        return gettype($this->default());
    }

    /**
     * Request input may carry "1" for true; store the type the default has.
     */
    public function cast(mixed $value): int|bool|string
    {
        return match ($this->type()) {
            'integer' => (int) $value,
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            default => (string) $value,
        };
    }

    public static function mfaFor(UserTypeEnum $userType): self
    {
        return match ($userType) {
            UserTypeEnum::CUSTOMER => self::CUSTOMER_MFA_ENABLED,
            UserTypeEnum::ADMIN => self::ADMIN_MFA_ENABLED,
        };
    }
}
