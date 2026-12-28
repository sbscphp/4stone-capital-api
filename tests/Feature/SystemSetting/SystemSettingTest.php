<?php

use App\Enums\AuditEventEnum;
use App\Enums\RoleEnum;
use App\Enums\SystemSettingEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\SystemSetting;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SystemSettingsSeeder;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    config(['auth.mfa.admin.always_on' => true, 'auth.mfa.customer.always_on' => true]);
    Notification::fake();
    $this->seed([RolesAndPermissionsSeeder::class, SystemSettingsSeeder::class]);
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::SUPER_ADMIN)->create(), ['*']);
});

it('seeds a default for every setting and keeps changed values when seeded again', function () {
    expect(SystemSetting::query()->count())->toBe(count(SystemSettingEnum::cases()));

    $this->patchJson('api/v1/admin/system-settings', ['settings' => ['customer_mfa_enabled' => false]])->assertOk();
    $this->seed(SystemSettingsSeeder::class);

    $settings = collect($this->getJson('api/v1/admin/system-settings')->assertOk()->json('data'));
    expect($settings->firstWhere('key', 'customer_mfa_enabled'))->toMatchArray(['type' => 'boolean', 'value' => false, 'default' => true])
        ->and($settings->firstWhere('key', 'admin_mfa_enabled')['value'])->toBeTrue();
});

it('turns MFA on and off for one user type at a time', function (string $key, string $audience, string $model, string $otherAudience, string $otherModel) {
    $signIn = fn (string $audience, string $model) => $this->postJson("api/v1/auth/{$audience}/signin", ['email' => $model::factory()->create()->email, 'password' => 'password'])
        ->assertOk()->json('data.mfa_required');

    $this->patchJson('api/v1/admin/system-settings', ['settings' => [$key => false]])->assertOk();
    expect($signIn($audience, $model))->toBeFalse()->and($signIn($otherAudience, $otherModel))->toBeTrue();

    $this->patchJson('api/v1/admin/system-settings', ['settings' => [$key => true]])->assertOk();
    expect($signIn($audience, $model))->toBeTrue();
})->with([
    'customers' => ['customer_mfa_enabled', 'client', Customer::class, 'admin', Admin::class],
    'staff' => ['admin_mfa_enabled', 'admin', Admin::class, 'client', Customer::class],
]);

it('accepts every common way to send a boolean', function (mixed $input, bool $expected) {
    SystemSetting::query()->where('key', 'customer_mfa_enabled')->update(['value' => json_encode(! $expected)]);

    $response = $this->patchJson('api/v1/admin/system-settings', ['settings' => ['customer_mfa_enabled' => $input]])->assertOk();

    expect(collect($response->json('data'))->firstWhere('key', 'customer_mfa_enabled')['value'])->toBe($expected);
})->with([
    [true, true], ['true', true], ['TRUE', true], [1, true], ['1', true],
    [false, false], ['false', false], ['False', false], [0, false], ['0', false],
]);

it('audits only the settings that change', function () {
    $this->patchJson('api/v1/admin/system-settings', ['settings' => ['customer_mfa_enabled' => '0', 'admin_mfa_enabled' => true]])->assertOk();

    $entry = AuditLog::query()->where('event', AuditEventEnum::SYSTEM_SETTING_UPDATED)->sole();
    expect($entry->old_values)->toBe(['customer_mfa_enabled' => true])->and($entry->new_values)->toBe(['customer_mfa_enabled' => false]);
});

it('rejects unknown settings and invalid values', function (array $settings, string $field) {
    $this->patchJson('api/v1/admin/system-settings', ['settings' => $settings])->assertJsonValidationErrors($field);
    expect(AuditLog::query()->count())->toBe(0);
})->with([
    'unknown' => [['nope' => 1], 'settings'],
    'not a boolean' => [['customer_mfa_enabled' => 'maybe'], 'settings.customer_mfa_enabled'],
    'null' => [['customer_mfa_enabled' => null], 'settings.customer_mfa_enabled'],
]);

it('lets the auditor view but not change settings', function () {
    Sanctum::actingAs(Admin::factory()->withRole(RoleEnum::AUDITOR)->create(), ['*']);

    $this->getJson('api/v1/admin/system-settings')->assertOk();
    $this->patchJson('api/v1/admin/system-settings', ['settings' => ['customer_mfa_enabled' => false]])->assertForbidden();
});
