<?php

use App\Enums\AuditEventEnum;
use App\Enums\PermissionEnum;
use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Role;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->superAdmin = Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create();
});

it('creates, changes and deletes a custom role, and audits each step', function () {
    Sanctum::actingAs($this->superAdmin, ['*']);

    $id = $this->postJson('api/v1/admin/roles', ['label' => 'Fund accountant', 'permissions' => ['transactions.view']])
        ->assertCreated()->assertJsonPath('data.name', 'fund_accountant')->assertJsonPath('data.is_built_in', false)->assertJsonPath('data.permissions', ['transactions.view'])
        ->json('data.id');
    expect($id)->toBe(Role::findByName('fund_accountant', 'admin')->uuid);

    $admin = Admin::factory()->create()->assignRole('fund_accountant');
    $this->patchJson("api/v1/admin/roles/{$id}", ['label' => 'Accountant', 'permissions' => ['reports.view']])
        ->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.name', 'accountant')->assertJsonPath('data.label', 'Accountant')->assertJsonPath('data.admins_count', 1);
    expect($admin->fresh()->can('reports.view'))->toBeTrue()->and($admin->fresh()->can('transactions.view'))->toBeFalse();

    $this->deleteJson("api/v1/admin/roles/{$id}")->assertUnprocessable();
    $admin->syncRoles('auditor');
    $this->deleteJson("api/v1/admin/roles/{$id}")->assertOk();
    $this->getJson("api/v1/admin/roles/{$id}")->assertNotFound();

    $entries = AuditLog::query()->orderBy('id')->get();
    expect($entries->pluck('event')->all())->toBe([AuditEventEnum::ROLE_CREATED, AuditEventEnum::ROLE_UPDATED, AuditEventEnum::ROLE_DELETED])
        ->and($entries[1]->old_values['permissions'])->toBe(['transactions.view'])
        ->and($entries[1]->new_values['permissions'])->toBe(['reports.view']);
});

it('rejects an invalid role', function (array $input, string $field) {
    Sanctum::actingAs($this->superAdmin, ['*']);

    $this->postJson('api/v1/admin/roles', ['label' => 'Valid', 'permissions' => ['reports.view'], ...$input])->assertJsonValidationErrors($field);
})->with([
    'label of a built-in role' => [['label' => 'Super-Admin'], 'label'],
    'label without letters' => [['label' => '!!!'], 'label'],
    'unknown permission' => [['permissions' => ['everything']], 'permissions.0'],
    'no permissions' => [['permissions' => []], 'permissions'],
]);

it('keeps a renamed role on its staff and accepts its own label again', function () {
    $role = Role::create(['name' => 'accountant', 'label' => 'Accountant', 'guard_name' => 'admin']);
    $admin = Admin::factory()->create()->assignRole($role);
    Sanctum::actingAs($this->superAdmin, ['*']);

    $this->patchJson("api/v1/admin/roles/{$role->uuid}", ['label' => 'ACCOUNTANT'])->assertOk()->assertJsonPath('data.name', 'accountant');
    $this->patchJson("api/v1/admin/roles/{$role->uuid}", ['label' => 'Super-Admin'])->assertJsonValidationErrors('label');
    $this->patchJson("api/v1/admin/roles/{$role->uuid}", ['label' => 'Fund lead'])->assertOk()->assertJsonPath('data.name', 'fund_lead');

    $this->getJson("api/v1/admin/users/{$admin->uuid}")->assertJsonPath('data.roles', ['fund_lead']);
});

it('does not rename a built-in role but lets the rest of it change', function () {
    Sanctum::actingAs($this->superAdmin, ['*']);
    $uri = 'api/v1/admin/roles/'.Role::findByName('auditor', 'admin')->uuid;

    $this->patchJson($uri, ['label' => 'Inspector'])->assertUnprocessable();
    $this->patchJson($uri, ['label' => 'Auditor', 'description' => 'Reads everything'])
        ->assertOk()->assertJsonPath('data.name', 'auditor')->assertJsonPath('data.description', 'Reads everything');
});

it('protects the super admin role and never deletes a built-in role', function () {
    Sanctum::actingAs($this->superAdmin, ['*']);

    $this->patchJson('api/v1/admin/roles/'.Role::findByName('super_admin', 'admin')->uuid, ['permissions' => ['reports.view']])->assertUnprocessable();
    $this->deleteJson('api/v1/admin/roles/'.Role::findByName('auditor', 'admin')->uuid)->assertUnprocessable();
});

it('does not let a role manager hand out access they lack', function () {
    $role = Role::create(['name' => 'manager', 'label' => 'Manager', 'guard_name' => 'admin']);
    $role->syncPermissions([PermissionEnum::ROLES_MANAGE->value, PermissionEnum::REPORTS_VIEW->value]);
    Sanctum::actingAs(Admin::factory()->create()->assignRole($role), ['*']);

    $this->postJson('api/v1/admin/roles', ['label' => 'Sneaky', 'permissions' => ['withdrawals.approve']])->assertForbidden();
    $this->patchJson('api/v1/admin/roles/'.Role::findByName('manager', 'admin')->uuid, ['permissions' => ['roles.manage', 'withdrawals.approve']])->assertForbidden();
    $this->patchJson('api/v1/admin/roles/'.Role::findByName('auditor', 'admin')->uuid, ['label' => 'Mine'])->assertForbidden();
    $this->postJson('api/v1/admin/roles', ['label' => 'Reporter', 'permissions' => ['reports.view']])->assertCreated();
});

it('keeps staff changes to built-in roles when seeded again, but adds permissions that are new', function () {
    Role::findByName('auditor', 'admin')->syncPermissions(['reports.view']);
    Permission::findByName('settings.view', 'admin')->delete();

    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Role::findByName('auditor', 'admin')->permissions->pluck('name')->sort()->values()->all())->toBe(['reports.view', 'settings.view']);
});

it('lists roles and permissions', function () {
    Sanctum::actingAs($this->superAdmin, ['*']);

    $this->getJson('api/v1/admin/roles')->assertOk()->assertJsonCount(count(RoleEnum::cases()), 'data')
        ->assertJsonPath('data.0.label', 'Super admin')->assertJsonPath('data.0.admins_count', 1)
        ->assertJsonPath('meta.per_page', 20)->assertJsonPath('meta.total', count(RoleEnum::cases()));
    $this->getJson('api/v1/admin/roles?per_page=2&page=2')->assertJsonCount(2, 'data')->assertJsonPath('data.0.name', 'relationship_manager');
    $this->getJson('api/v1/admin/roles?search=compliance')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.name', 'compliance_officer');
    $this->getJson('api/v1/admin/roles?sort=label')->assertJsonPath('data.0.name', 'auditor');
    $this->getJson('api/v1/admin/permissions')->assertOk()->assertJsonCount(count(PermissionEnum::cases()), 'data')
        ->assertJsonPath('data.0', ['name' => 'admins.view', 'label' => 'Admins view', 'resource' => 'admins']);
});
