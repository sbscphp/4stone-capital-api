<?php

use App\Enums\OtpPurposeEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\OneTimePassword;
use App\Notifications\Auth\OneTimePasswordNotification;
use App\Services\Auth\AuthService;
use App\Services\Otp\OtpService;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Sleep;

beforeEach(function () {
    Sleep::fake();
    Notification::fake();
    config(['auth.mfa.admin.always_on' => true, 'auth.mfa.customer.always_on' => true]);
});

dataset('otp audiences', [
    'customer' => ['client', Customer::class],
    'admin' => ['admin', Admin::class],
]);

it('completes the sign-in when a login code is verified', function (string $audience, string $model) {
    $account = $model::factory()->create();
    $pending = pendingToken($audience, $account);

    $full = callAs($pending, 'POST', "auth/{$audience}/otp/verify", ['purpose' => 'login', 'code' => sentCode($account)])
        ->assertOk()
        ->assertJsonPath('data.mfa_required', false)
        ->assertJsonPath('data.user.id', $account->uuid)
        ->json('data.token');

    callAs($full, 'GET', "{$audience}/settings")->assertOk();
    callAs($pending, 'GET', "{$audience}/settings")->assertUnauthorized();
})->with('otp audiences');

it('ignores metadata the purpose does not accept, such as a forged ip', function () {
    $customer = Customer::factory()->create();

    callAs(pendingToken('client', $customer), 'POST', 'auth/client/otp/verify', [
        'purpose' => 'login', 'code' => sentCode($customer), 'metadata' => ['ip' => '6.6.6.6'],
    ])->assertOk();

    expect($customer->fresh()->last_login_ip)->toBe('127.0.0.1');
});

it('does not complete anything when the code is wrong', function () {
    $customer = Customer::factory()->create();
    $pending = pendingToken('client', $customer);
    $wrong = sentCode($customer) === '000000' ? '111111' : '000000';

    callAs($pending, 'POST', 'auth/client/otp/verify', ['purpose' => 'login', 'code' => $wrong])->assertUnprocessable();

    expect($customer->fresh()->last_login_at)->toBeNull()
        ->and($customer->tokens()->count())->toBe(1);
});

it('generates a code, reusing the one just sent until the cooldown ends', function () {
    $this->freezeSecond();
    $customer = Customer::factory()->create();
    $pending = pendingToken('client', $customer);

    callAs($pending, 'POST', 'auth/client/otp/generate', ['purpose' => 'login'])
        ->assertOk()
        ->assertJsonPath('data', [
            'purpose' => 'login',
            'expires_at' => now()->addMinutes(10)->toJSON(),
            'resend_available_at' => now()->addMinute()->toJSON(),
        ]);
    Notification::assertCount(1);

    $this->travel(61)->seconds();
    callAs($pending, 'POST', 'auth/client/otp/generate', ['purpose' => 'login'])->assertOk();
    Notification::assertCount(2);
});

it('refuses login codes to a finished session', function (string $action) {
    $customer = Customer::factory()->create();

    callAs($customer->createToken('current')->plainTextToken, 'POST', "auth/client/otp/{$action}", ['purpose' => 'login', 'code' => '123456'])->assertForbidden();

    Notification::assertNothingSent();
    expect(OneTimePassword::query()->count())->toBe(0);
})->with(['generate', 'resend', 'verify']);

it('rejects an unknown purpose and a malformed code', function () {
    $pending = pendingToken('client', Customer::factory()->create());

    callAs($pending, 'POST', 'auth/client/otp/generate', ['purpose' => 'other'])->assertJsonValidationErrors('purpose');
    callAs($pending, 'POST', 'auth/client/otp/verify', ['purpose' => 'login', 'code' => '12345'])->assertJsonValidationErrors('code');
});

it('requires a token', function (string $action) {
    $this->postJson("api/v1/auth/client/otp/{$action}", ['purpose' => 'login'])->assertUnauthorized();
})->with(['generate', 'resend', 'verify']);

it('words the email for the purpose and includes the code', function (OtpPurposeEnum $purpose) {
    $mail = (new OneTimePasswordNotification('123456', $purpose))->toMail(new Customer);

    expect($mail->subject)->toBe($purpose->emailContent()['subject'])
        ->and($mail->introLines)->toContain($purpose->emailContent()['instruction'], '**123456**', $purpose->emailContent()['warning']);
})->with(OtpPurposeEnum::cases());

it('accepts a code only for the metadata it was requested with', function () {
    $customer = Customer::factory()->create();
    $customer->withAccessToken($customer->createToken('mfa', [AuthService::MFA_ONLY])->accessToken);
    $otpService = app(OtpService::class);
    $otpService->generate($customer, OtpPurposeEnum::LOGIN, ['record_id' => 'A', 'amount' => 500]);
    $code = sentCode($customer);

    foreach ([['record_id' => 'B', 'amount' => 500], ['record_id' => 'A'], []] as $metadata) {
        expect(fn () => $otpService->verify($customer, OtpPurposeEnum::LOGIN, $code, $metadata))
            ->toThrow(ApiException::class, 'This code is incorrect or has expired.');
    }
    expect(OneTimePassword::query()->sole()->attempts)->toBe(3);

    $result = $otpService->verify($customer, OtpPurposeEnum::LOGIN, $code, ['amount' => 500, 'record_id' => 'A']);
    expect($result['account']->is($customer))->toBeTrue();
});

it('does not pass off a recent code as one for different metadata', function () {
    $customer = Customer::factory()->create();
    $customer->withAccessToken($customer->createToken('mfa', [AuthService::MFA_ONLY])->accessToken);
    $otpService = app(OtpService::class);
    $otpService->generate($customer, OtpPurposeEnum::LOGIN, ['record_id' => 'A']);

    $otpService->generate($customer, OtpPurposeEnum::LOGIN, ['record_id' => 'A']);
    expect(fn () => $otpService->generate($customer, OtpPurposeEnum::LOGIN, ['record_id' => 'B']))->toThrow(ApiException::class, 'moments ago');
    Notification::assertCount(1);

    $this->travel(61)->seconds();
    $otpService->generate($customer, OtpPurposeEnum::LOGIN, ['record_id' => 'B']);
    expect(fn () => $otpService->verify($customer, OtpPurposeEnum::LOGIN, sentCode($customer), ['record_id' => 'A']))->toThrow(ApiException::class);
});
