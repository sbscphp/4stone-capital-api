<?php

use App\Enums\AuditEventEnum;
use App\Enums\OtpPurposeEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\OneTimePassword;
use App\Notifications\Auth\OneTimePasswordNotification;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    Notification::fake();
    config(['auth.mfa.admin.always_on' => true, 'auth.mfa.customer.always_on' => true]);
});

dataset('mfa audiences', [
    'customer' => ['client', Customer::class, 'customer'],
    'admin' => ['admin', Admin::class, 'admin'],
]);

it('gives a token without access until the emailed code is entered', function (string $audience, string $model) {
    $account = $model::factory()->create();

    $response = $this->postJson("api/v1/auth/{$audience}/signin", ['email' => $account->email, 'password' => 'password'])
        ->assertOk()->assertJsonPath('data.mfa_required', true)->assertJsonMissingPath('data.user');
    $pending = $response->json('data.token');

    callAs($pending, 'GET', "{$audience}/settings")->assertForbidden();
    callAs($pending, 'PUT', "{$audience}/settings/password")->assertForbidden();
    expect($account->fresh()->last_login_at)->toBeNull();

    $full = callAs($pending, 'POST', "auth/{$audience}/mfa/verify", ['code' => sentCode($account)])
        ->assertOk()
        ->assertJsonPath('data.mfa_required', false)
        ->assertJsonPath('data.user.id', $account->uuid)
        ->json('data.token');

    callAs($full, 'GET', "{$audience}/settings")->assertOk()->assertJsonPath('data.mfa', ['enabled' => true, 'always_on' => true]);
    callAs($full, 'POST', "auth/{$audience}/mfa/verify", ['code' => '123456'])->assertForbidden();
    callAs($pending, 'POST', "auth/{$audience}/mfa/verify", ['code' => '123456'])->assertUnauthorized();
    expect($account->fresh()->last_login_at)->not->toBeNull();
})->with('mfa audiences');

it('protects the code at rest and on the queue', function () {
    $customer = Customer::factory()->create();
    pendingToken('client', $customer);

    expect(OneTimePassword::query()->sole()->code_hash)->not->toContain(sentCode($customer))
        ->and(new OneTimePasswordNotification('123456', OtpPurposeEnum::LOGIN))->toBeInstanceOf(ShouldBeEncrypted::class);
});

it('accepts a code only once', function () {
    $customer = Customer::factory()->create();
    $first = pendingToken('client', $customer);
    $second = pendingToken('client', $customer);
    $code = sentCode($customer);

    callAs($first, 'POST', 'auth/client/mfa/verify', ['code' => $code])->assertOk();
    callAs($second, 'POST', 'auth/client/mfa/verify', ['code' => $code])->assertUnprocessable();
});

it('rejects an expired code', function () {
    $customer = Customer::factory()->create();
    $pending = pendingToken('client', $customer);

    $this->travel(11)->minutes();

    callAs($pending, 'POST', 'auth/client/mfa/verify', ['code' => sentCode($customer)])->assertUnprocessable();
});

it('does not accept the code of another account', function () {
    [$mine, $theirs] = Customer::factory()->count(2)->create();
    $pending = pendingToken('client', $mine);
    pendingToken('client', $theirs);
    $code = sentCode($theirs);
    OneTimePassword::query()->where('account_id', $mine->id)->update(['code_hash' => 'different']);

    callAs($pending, 'POST', 'auth/client/mfa/verify', ['code' => $code])->assertUnprocessable();
});

it('locks the account after repeated wrong codes, and a correct password does not reset the count', function () {
    $customer = Customer::factory()->create();
    $pending = pendingToken('client', $customer);
    $wrong = sentCode($customer) === '000000' ? '111111' : '000000';

    foreach (range(1, 3) as $attempt) {
        callAs($pending, 'POST', 'auth/client/mfa/verify', ['code' => $wrong])->assertUnprocessable();
    }
    $pending = pendingToken('client', $customer);
    foreach (range(1, 2) as $attempt) {
        callAs($pending, 'POST', 'auth/client/mfa/verify', ['code' => $wrong])->assertUnprocessable();
    }

    callAs($pending, 'POST', 'auth/client/mfa/verify', ['code' => sentCode($customer)])->assertTooManyRequests();
    callAs($pending, 'POST', 'auth/client/otp/resend', ['purpose' => 'login'])->assertTooManyRequests();
    expect(AuditLog::query()->where('event', AuditEventEnum::OTP_FAILED)->count())->toBe(5)
        ->and(AuditLog::query()->where('event', AuditEventEnum::LOGIN_LOCKED)->count())->toBe(1);
});

it('resends a fresh code only after the cooldown', function () {
    $customer = Customer::factory()->create();
    $pending = pendingToken('client', $customer);

    callAs($pending, 'POST', 'auth/client/otp/resend', ['purpose' => 'login'])->assertTooManyRequests();
    Notification::assertCount(1);

    $this->travel(61)->seconds();
    callAs($pending, 'POST', 'auth/client/otp/resend', ['purpose' => 'login'])->assertOk();
    Notification::assertCount(2);
    callAs($pending, 'POST', 'auth/client/mfa/verify', ['code' => sentCode($customer)])->assertOk();
});

it('signs out the current session only', function (string $audience, string $model) {
    $account = $model::factory()->create();
    $current = $account->createToken('current')->plainTextToken;
    $other = $account->createToken('other')->plainTextToken;

    callAs($current, 'POST', "auth/{$audience}/signout")->assertOk();

    callAs($current, 'GET', "{$audience}/settings")->assertUnauthorized();
    callAs($other, 'GET', "{$audience}/settings")->assertOk();
    expect(AuditLog::query()->sole()->event)->toBe(AuditEventEnum::LOGGED_OUT);
})->with('mfa audiences');

it('requires a session to sign out', function () {
    $this->postJson('api/v1/auth/client/signout')->assertUnauthorized();
});
