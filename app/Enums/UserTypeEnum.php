<?php

namespace App\Enums;

use App\Enums\Concerns\HasEnumHelpers;
use App\Models\Admin;
use App\Models\Customer;

/**
 * The two kinds of login. Auth routes carry one of these, so shared auth code always knows which
 * table to look in: the same email may belong to an admin and a customer.
 */
enum UserTypeEnum: string
{
    use HasEnumHelpers;

    case ADMIN = 'admin';
    case CUSTOMER = 'customer';

    public function label(): string
    {
        return match ($this) {
            self::ADMIN => 'Admin',
            self::CUSTOMER => 'Customer',
        };
    }

    /**
     * @return class-string<Admin|Customer>
     */
    public function model(): string
    {
        return match ($this) {
            self::ADMIN => Admin::class,
            self::CUSTOMER => Customer::class,
        };
    }

    /**
     * Password broker name in config/auth.php.
     */
    public function passwordBroker(): string
    {
        return match ($this) {
            self::ADMIN => 'admins',
            self::CUSTOMER => 'customers',
        };
    }

    public static function forAccount(Admin|Customer $account): self
    {
        return $account instanceof Admin ? self::ADMIN : self::CUSTOMER;
    }
}
