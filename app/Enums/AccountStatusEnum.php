<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

/**
 * Login status shared by admins and customers. A non-active account cannot authenticate.
 */
enum AccountStatusEnum: string
{
    use HasEnumHelpers;

    case ACTIVE = 'active';
    case INACTIVE = 'inactive';
    case SUSPENDED = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::ACTIVE => 'Active',
            self::INACTIVE => 'Inactive',
            self::SUSPENDED => 'Suspended',
        };
    }

    public function canAuthenticate(): bool
    {
        return $this === self::ACTIVE;
    }
}
