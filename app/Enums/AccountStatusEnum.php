<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

/**
 * Login status shared by admins and customers. A non-active account cannot authenticate.
 * PENDING is for invited staff who have not set a password yet; only accepting the invite ends it.
 */
enum AccountStatusEnum: string
{
    use HasEnumHelpers;

    case PENDING = 'pending';
    case ACTIVE = 'active';
    case INACTIVE = 'inactive';
    case SUSPENDED = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::PENDING => 'Pending',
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
