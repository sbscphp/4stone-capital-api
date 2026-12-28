<?php

use App\Enums\AuditEventEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Notifications\Auth\ResetPasswordNotification;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    Http::preventStrayRequests();
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
});

dataset('password audiences', [
    'customer' => ['client', Customer::class, 'customers', 'https://portal.4stone.test'],
    'admin' => ['admin', Admin::class, 'admins', 'https://office.4stone.test'],
]);

function resetPayload(string $email, string $token, string $password = 'New-Secret-123'): array
{
    return ['email' => $email, 'token' => $token, 'password' => $password, 'password_confirmation' => $password];
}

it('emails a reset link to the matching frontend, and the link works', function (string $audience, string $model, string $broker, string $frontend) {
    config(['app.frontend_urls' => ['customer' => 'https://portal.4stone.test', 'admin' => 'https://office.4stone.test/']]);
    Notification::fake();
    $account = $model::factory()->create();
    $account->createToken('old session');

    $this->postJson("api/v1/auth/{$audience}/password/forgot", ['email' => $account->email])->assertOk();

    $url = null;
    Notification::assertSentTo($account, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($account, &$url) {
        $url = $notification->toMail($account)->actionUrl;

        return $notification instanceof ShouldBeEncrypted;
    });
    expect($url)->toStartWith("{$frontend}/reset-password?token=")->not->toContain($account->email);

    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    $this->postJson("api/v1/auth/{$audience}/password/reset", resetPayload($account->email, $query['token']))->assertOk();

    expect(Hash::check('New-Secret-123', $account->fresh()->password))->toBeTrue()
        ->and($account->tokens()->count())->toBe(0)
        ->and(AuditLog::query()->orderBy('id')->pluck('event')->all())->toBe([AuditEventEnum::PASSWORD_RESET_REQUESTED, AuditEventEnum::PASSWORD_RESET]);

    // Single use.
    $this->postJson("api/v1/auth/{$audience}/password/reset", resetPayload($account->email, $query['token'], 'Another-Secret-1'))->assertUnprocessable();
})->with('password audiences');

it('gives the same forgot-password answer for unknown and suspended accounts, and sends nothing', function (string $audience, string $model) {
    Notification::fake();
    $active = $model::factory()->create();
    $suspended = $model::factory()->suspended()->create();

    $expected = $this->postJson("api/v1/auth/{$audience}/password/forgot", ['email' => $active->email])->assertOk()->json('message');

    foreach (['nobody@4stone.test', $suspended->email] as $email) {
        $this->postJson("api/v1/auth/{$audience}/password/forgot", ['email' => $email])->assertOk()->assertJsonPath('message', $expected);
    }

    Notification::assertCount(1);
})->with('password audiences');

it('rejects an expired token, an unknown email and a token from the other audience', function () {
    $admin = Admin::factory()->create(['email' => 'staff@4stone.test']);
    $customer = Customer::factory()->create(['email' => 'staff@4stone.test']);
    $adminToken = Password::broker('admins')->createToken($admin);
    $customerToken = Password::broker('customers')->createToken($customer);
    $message = 'This password reset link is invalid or has expired.';

    $this->postJson('api/v1/auth/admin/password/reset', resetPayload('staff@4stone.test', $customerToken))->assertUnprocessable()->assertJsonPath('message', $message);
    $this->postJson('api/v1/auth/admin/password/reset', resetPayload('nobody@4stone.test', $adminToken))->assertUnprocessable()->assertJsonPath('message', $message);

    $this->travel(31)->minutes();
    $this->postJson('api/v1/auth/admin/password/reset', resetPayload('staff@4stone.test', $adminToken))->assertUnprocessable()->assertJsonPath('message', $message);

    expect(Hash::check('password', $admin->fresh()->password))->toBeTrue();
});

it('lifts a sign-in lockout once the password is reset', function () {
    $customer = Customer::factory()->create();
    foreach (range(1, 5) as $attempt) {
        $this->postJson('api/v1/auth/client/signin', ['email' => $customer->email, 'password' => 'nope']);
    }

    $this->postJson('api/v1/auth/client/password/reset', resetPayload($customer->email, Password::broker('customers')->createToken($customer)))->assertOk();

    $this->postJson('api/v1/auth/client/signin', ['email' => $customer->email, 'password' => 'New-Secret-123'])->assertOk();
});

it('changes the password, keeping only the current session', function (string $audience, string $model, string $broker) {
    $account = $model::factory()->create();
    $account->createToken('other session');
    $current = $account->createToken('current session');
    $resetToken = Password::broker($broker)->createToken($account);

    $this->withToken($current->plainTextToken)->putJson("api/v1/{$audience}/settings/password", [
        'current_password' => 'password', 'password' => 'New-Secret-123', 'password_confirmation' => 'New-Secret-123',
    ])->assertOk();

    expect(Hash::check('New-Secret-123', $account->fresh()->password))->toBeTrue()
        ->and($account->tokens()->pluck('id')->all())->toBe([$current->accessToken->id])
        ->and(Password::broker($broker)->tokenExists($account, $resetToken))->toBeFalse()
        ->and(AuditLog::query()->sole()->event)->toBe(AuditEventEnum::PASSWORD_CHANGED);
})->with('password audiences');

it('rejects an invalid password change', function (array $input, string $field) {
    $customer = Customer::factory()->create();

    $this->withToken($customer->createToken('current')->plainTextToken)->putJson('api/v1/client/settings/password', [
        'current_password' => 'password', 'password' => 'New-Secret-123', 'password_confirmation' => 'New-Secret-123', ...$input,
    ])->assertUnprocessable()->assertJsonValidationErrors($field);

    expect(Hash::check('password', $customer->fresh()->password))->toBeTrue();
})->with([
    'wrong current password' => [['current_password' => 'nope'], 'current_password'],
    'unconfirmed' => [['password_confirmation' => 'Different-123'], 'password'],
    'too short' => [['password' => 'Short-1', 'password_confirmation' => 'Short-1'], 'password'],
    'no number' => [['password' => 'No-Numbers-Here', 'password_confirmation' => 'No-Numbers-Here'], 'password'],
    'no special character' => [['password' => 'NoSymbols123', 'password_confirmation' => 'NoSymbols123'], 'password'],
    'no upper case' => [['password' => 'lower-case-123', 'password_confirmation' => 'lower-case-123'], 'password'],
]);

it('rejects reusing the current password', function () {
    $customer = Customer::factory()->create(['password' => 'Old-Secret-123']);

    $this->withToken($customer->createToken('current')->plainTextToken)->putJson('api/v1/client/settings/password', [
        'current_password' => 'Old-Secret-123', 'password' => 'Old-Secret-123', 'password_confirmation' => 'Old-Secret-123',
    ])->assertJsonValidationErrors('password');
});

it('allows a password change only with a token for that audience', function () {
    $this->putJson('api/v1/client/settings/password')->assertUnauthorized();

    $this->withToken(Customer::factory()->create()->createToken('current')->plainTextToken)
        ->putJson('api/v1/admin/settings/password')->assertForbidden();
});
