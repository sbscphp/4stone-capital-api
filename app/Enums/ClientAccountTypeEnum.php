<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;

enum ClientAccountTypeEnum: string
{
    use HasEnumHelpers;

    case INDIVIDUAL = 'individual';
    case JOINT = 'joint';
    case INSTITUTIONAL = 'institutional';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /**
     * Types whose members see each other's actions on the account.
     *
     * @return array<int, self>
     */
    public static function sharingActivity(): array
    {
        return [self::JOINT, self::INSTITUTIONAL];
    }

    /**
     * Whether members also see each other's sign-in and security activity, which belongs to the
     * person and not to the account.
     */
    public function sharesSignInActivity(): bool
    {
        return $this === self::JOINT;
    }
}
