<?php

use App\Enums\AuditEventEnum;
use App\Enums\RoleEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Customer;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    config(['auth.mfa.admin.always_on' => false, 'auth.mfa.customer.always_on' => false]);
});

dataset('audiences', [
    'customer' => ['client', Customer::class],
    'admin' => ['admin', Admin::class],
]);

it('signs in and returns a token that works on its own audience', function (string $audience, string $model) {
    $account = $model::factory()->create(['email' => 'ada@4stone.test']);
    Route::middleware(['api', 'auth:sanctum', 'user.type:'.($audience === 'admin' ? 'admin' : 'customer')])->get('api/_test/area', fn () => 'ok');

    $response = $this->postJson("api/v1/auth/{$audience}/signin", ['email' => ' ADA@4stone.test', 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('data.token_type', 'Bearer')
        ->assertJsonPath('data.user.id', $account->uuid)
        ->assertJsonMissingPath('data.user.password');

    expect($response->json('data.expires_at'))->not->toBeNull()
        ->and($account->fresh()->last_login_at)->not->toBeNull()
        ->and(AuditLog::query()->where('event', AuditEventEnum::LOGIN_SUCCEEDED)->where('actor_type', $model)->count())->toBe(1);

    $this->withToken($response->json('data.token'))->getJson('api/_test/area')->assertOk();
})->with('audiences');

it('returns the roles of an admin', function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = Admin::factory()->withRole(RoleEnum::AUDITOR)->create();

    $this->postJson('api/v1/auth/admin/signin', ['email' => $admin->email, 'password' => 'password'])
        ->assertOk()
        ->assertJsonPath('data.user.roles', ['auditor']);
});

it('answers a wrong password and an unknown email identically', function (string $audience, string $model) {
    $account = $model::factory()->create();

    $wrongPassword = $this->postJson("api/v1/auth/{$audience}/signin", ['email' => $account->email, 'password' => 'nope']);
    $unknownEmail = $this->postJson("api/v1/auth/{$audience}/signin", ['email' => 'nobody@4stone.test', 'password' => 'nope']);

    $wrongPassword->assertUnauthorized();
    $unknownEmail->assertUnauthorized();
    expect($unknownEmail->json('message'))->toBe($wrongPassword->json('message'))
        ->and($account->tokens()->count())->toBe(0);
    Sleep::assertSleptTimes(2);
})->with('audiences');

it('keeps the credentials of an admin and a customer with the same email apart', function () {
    Admin::factory()->create(['email' => 'staff@4stone.test', 'password' => 'Admin-secret-1']);
    Customer::factory()->create(['email' => 'staff@4stone.test', 'password' => 'Customer-secret-1']);

    $this->postJson('api/v1/auth/admin/signin', ['email' => 'staff@4stone.test', 'password' => 'Customer-secret-1'])->assertUnauthorized();
    $this->postJson('api/v1/auth/client/signin', ['email' => 'staff@4stone.test', 'password' => 'Admin-secret-1'])->assertUnauthorized();
    $this->postJson('api/v1/auth/admin/signin', ['email' => 'staff@4stone.test', 'password' => 'Admin-secret-1'])->assertOk();
});

it('refuses a suspended account, but says so only when the password is right', function (string $audience, string $model) {
    $account = $model::factory()->suspended()->create();

    $this->postJson("api/v1/auth/{$audience}/signin", ['email' => $account->email, 'password' => 'nope'])->assertUnauthorized();
    $this->postJson("api/v1/auth/{$audience}/signin", ['email' => $account->email, 'password' => 'password'])->assertForbidden();

    expect($account->tokens()->count())->toBe(0);
})->with('audiences');

it('locks sign-in after repeated failures until the window ends', function () {
    $customer = Customer::factory()->create();

    foreach (range(1, 5) as $attempt) {
        $this->postJson('api/v1/auth/client/signin', ['email' => $customer->email, 'password' => 'nope'])->assertUnauthorized();
    }

    $this->postJson('api/v1/auth/client/signin', ['email' => $customer->email, 'password' => 'password'])->assertTooManyRequests();
    expect(AuditLog::query()->where('event', AuditEventEnum::LOGIN_LOCKED)->count())->toBe(1);

    $this->travel(16)->minutes();
    $this->postJson('api/v1/auth/client/signin', ['email' => $customer->email, 'password' => 'password'])->assertOk();
});

it('throttles sign-in requests from one address', function () {
    foreach (range(1, 10) as $attempt) {
        $this->postJson('api/v1/auth/client/signin', ['email' => 'nobody@4stone.test']);
    }

    $this->postJson('api/v1/auth/client/signin', ['email' => 'nobody@4stone.test'])->assertTooManyRequests();
});

it('requires an email and a password', function () {
    $this->postJson('api/v1/auth/client/signin')->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
});

it('ends an idle admin session but not an idle customer session', function () {
    Route::middleware(['api', 'auth:sanctum'])->get('api/_test/me', fn () => 'ok');
    $adminToken = $this->postJson('api/v1/auth/admin/signin', ['email' => Admin::factory()->create()->email, 'password' => 'password'])->json('data.token');
    $customerToken = $this->postJson('api/v1/auth/client/signin', ['email' => Customer::factory()->create()->email, 'password' => 'password'])->json('data.token');

    $check = function (string $token) {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->getJson('api/_test/me');
    };

    // Activity at 10 minutes keeps the session alive at 20.
    $this->travel(10)->minutes();
    $check($adminToken)->assertOk();
    $this->travel(10)->minutes();
    $check($adminToken)->assertOk();

    $this->travel(16)->minutes();
    $check($adminToken)->assertUnauthorized();
    $check($customerToken)->assertOk();

    $this->travel(120)->minutes();
    $check($customerToken)->assertUnauthorized();
});
