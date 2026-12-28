<?php

namespace App\Policies;

use App\Enums\PermissionEnum;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\Role;
use Illuminate\Auth\Access\Response;

class AdminPolicy
{
    /**
     * Covers every change to a staff account. Staff with more access than the actor are out of
     * reach: otherwise changing their email and resetting the password would take over the account.
     */
    public function update(Admin|Customer $user, Admin $admin): Response
    {
        if (! $user->can(PermissionEnum::ADMINS_UPDATE->value)) {
            return Response::deny('You cannot manage staff accounts.');
        }

        return $admin->roles->every(fn (Role $role): bool => $user->can('assign', $role))
            ? Response::allow()
            : Response::deny('You cannot manage a staff member who has more access than you.');
    }
}
