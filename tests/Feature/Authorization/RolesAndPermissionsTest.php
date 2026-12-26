<?php

use App\Enums\PermissionEnum;
use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\Customer;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    Route::middleware(['auth:sanctum', 'user.type:admin', 'permission:'.PermissionEnum::WITHDRAWALS_APPROVE->value])
        ->post('api/_test/withdrawals/approve', fn () => 'approved');
});

it('seeds every permission and role on the admin guard and is safe to re-run', function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Permission::where('guard_name', 'admin')->count())->toBe(count(PermissionEnum::cases()))
        ->and(Role::where('guard_name', 'admin')->count())->toBe(count(RoleEnum::cases()));
});

it('allows an admin whose role has the permission', function () {
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::OPERATIONS)->create());

    $this->postJson('api/_test/withdrawals/approve')->assertOk();
});

it('forbids an admin whose role lacks the permission', function () {
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::CONTENT_EDITOR)->create());

    $this->postJson('api/_test/withdrawals/approve')->assertForbidden();
});

it('lets super admins through every gate', function () {
    $admin = Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create();

    expect($admin->can('any-ability-not-defined'))->toBeTrue();
});

it('gives the auditor view permissions only', function () {
    $auditor = Admin::factory()->withRole(RoleEnum::AUDITOR)->create();

    expect($auditor->can(PermissionEnum::TRANSACTIONS_VIEW->value))->toBeTrue()
        ->and($auditor->can(PermissionEnum::WITHDRAWALS_APPROVE->value))->toBeFalse();
});

it('grants customers no permissions', function () {
    $customer = Customer::factory()->create();

    expect($customer->can(PermissionEnum::CUSTOMERS_VIEW->value))->toBeFalse();
});

it('seeds roles through DatabaseSeeder, which mutes model events', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Role::findByName(RoleEnum::AUDITOR->value, 'admin')->permissions)->not->toBeEmpty();
});
