<?php

use App\Enums\AuditEventEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Customer;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

dataset('setting audiences', [
    'customer' => ['client', Customer::class, 'customer'],
    'admin' => ['admin', Admin::class, 'admin'],
]);

it('lets the user switch MFA on and off when it is not always on', function (string $audience, string $model, string $type) {
    config(["auth.mfa.{$type}.always_on" => false]);
    $account = $model::factory()->create();
    $token = $account->createToken('current')->plainTextToken;

    callAs($token, 'PATCH', "{$audience}/settings", ['mfa' => ['enabled' => true], 'current_password' => 'password'])
        ->assertOk()->assertJsonPath('data.mfa', ['enabled' => true, 'always_on' => false]);
    $this->postJson("api/v1/auth/{$audience}/signin", ['email' => $account->email, 'password' => 'password'])
        ->assertOk()->assertJsonPath('data.mfa_required', true);

    callAs($token, 'PATCH', "{$audience}/settings", ['mfa' => ['enabled' => false], 'current_password' => 'nope'])->assertJsonValidationErrors('current_password');
    expect($account->fresh()->is_mfa_enabled)->toBeTrue();

    callAs($token, 'PATCH', "{$audience}/settings", ['mfa' => ['enabled' => false], 'current_password' => 'password'])
        ->assertOk()->assertJsonPath('data.mfa.enabled', false);
    $this->postJson("api/v1/auth/{$audience}/signin", ['email' => $account->email, 'password' => 'password'])
        ->assertOk()->assertJsonPath('data.mfa_required', false);
    expect(AuditLog::query()->whereIn('event', [AuditEventEnum::MFA_ENABLED, AuditEventEnum::MFA_DISABLED])->count())->toBe(2);
})->with('setting audiences');

it('refuses to switch MFA off when it is always on for that user type only', function (string $audience, string $model, string $type) {
    config(['auth.mfa.admin.always_on' => $type === 'admin', 'auth.mfa.customer.always_on' => $type === 'customer']);
    $account = $model::factory()->create();
    $other = $type === 'admin' ? Customer::factory()->create() : Admin::factory()->create();

    callAs($account->createToken('current')->plainTextToken, 'PATCH', "{$audience}/settings", ['mfa' => ['enabled' => false], 'current_password' => 'password'])
        ->assertForbidden()->assertJsonPath('message', 'Multi-factor authentication is required and cannot be turned off.');

    expect($account->fresh()->requiresMfa())->toBeTrue()
        ->and($other->fresh()->requiresMfa())->toBeFalse();
})->with('setting audiences');

it('leaves settings that are not sent unchanged', function () {
    $customer = Customer::factory()->create();
    $customer->forceFill(['is_mfa_enabled' => true])->save();

    callAs($customer->createToken('current')->plainTextToken, 'PATCH', 'client/settings')->assertOk();

    expect($customer->fresh()->is_mfa_enabled)->toBeTrue();
});

it('needs the password and a value to change MFA', function () {
    $token = Customer::factory()->create()->createToken('current')->plainTextToken;

    callAs($token, 'PATCH', 'client/settings', ['mfa' => ['enabled' => true]])->assertJsonValidationErrors('current_password');
    callAs($token, 'PATCH', 'client/settings', ['mfa' => ['enabled' => null], 'current_password' => 'password'])->assertJsonValidationErrors('mfa.enabled');
});
