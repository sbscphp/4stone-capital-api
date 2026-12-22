<?php

use App\Models\Admin;
use App\Models\Customer;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    Route::middleware(['auth:sanctum', 'user.type:admin'])->get('api/_test/admin', fn () => 'admin area');
    Route::middleware(['auth:sanctum', 'user.type:customer'])->get('api/_test/client', fn () => 'client area');
});

it('rejects unauthenticated requests', function () {
    $this->getJson('api/_test/client')->assertUnauthorized();
});

it('lets each audience into its own routes only', function () {
    Sanctum::actingAs(Customer::factory()->create());
    $this->getJson('api/_test/client')->assertOk();
    $this->getJson('api/_test/admin')->assertForbidden();

    Sanctum::actingAs(Admin::factory()->create());
    $this->getJson('api/_test/admin')->assertOk();
    $this->getJson('api/_test/client')->assertForbidden();
});

it('blocks suspended accounts even with a valid token', function () {
    Sanctum::actingAs(Customer::factory()->suspended()->create());

    $this->getJson('api/_test/client')->assertForbidden();
});

it('allows the same email to exist as an admin and a customer', function () {
    $admin = Admin::factory()->create(['email' => 'staff@4stone.test']);
    $customer = Customer::factory()->create(['email' => 'staff@4stone.test']);

    expect($admin->uuid)->not->toBe($customer->uuid);
});
