<?php

namespace App\Policies;

use App\Enums\PermissionEnum;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\Role;
use Illuminate\Auth\Access\Response;
use Spatie\Permission\Models\Permission;

/**
 * Super admins skip these checks through Gate::before.
 */
class RolePolicy
{
    /**
     * Whether the actor may give this role to someone: only a role with no more access than their own.
     */
    public function assign(Admin|Customer $user, Role $role): Response
    {
        $isWithinReach = ! $role->isSuperAdmin()
            && $role->permissions->every(fn (Permission $permission): bool => $user->can($permission->name));

        return $isWithinReach ? Response::allow() : Response::deny('This role has more access than you do.');
    }

    public function update(Admin|Customer $user, Role $role): Response
    {
        return $user->can(PermissionEnum::ROLES_MANAGE->value)
            ? $this->assign($user, $role)
            : Response::deny('You cannot manage roles.');
    }

    public function delete(Admin|Customer $user, Role $role): Response
    {
        return $this->update($user, $role);
    }
}
