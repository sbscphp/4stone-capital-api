<?php

namespace Database\Seeders;

use App\Enums\PermissionEnum;
use App\Enums\RoleEnum;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Syncs PermissionEnum and RoleEnum to the database for the `admin` guard.
 * Safe to run on every deploy: it creates what is missing and keeps the changes staff made to the
 * built-in roles. A permission added to the enums later is given to the roles that list it.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $newPermissions = [];

        foreach (PermissionEnum::cases() as $permission) {
            if (Permission::findOrCreate($permission->value, Role::GUARD)->wasRecentlyCreated) {
                $newPermissions[] = $permission->value;
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (RoleEnum::cases() as $roleEnum) {
            $role = Role::findOrCreate($roleEnum->value, Role::GUARD);
            $permissions = array_column($roleEnum->permissions(), 'value');

            if ($role->wasRecentlyCreated || $role->isSuperAdmin()) {
                $role->syncPermissions($permissions);
            } else {
                $role->givePermissionTo(array_intersect($permissions, $newPermissions));
            }

            if ($role->label === null) {
                $role->update(['label' => $roleEnum->label()]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
