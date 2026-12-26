<?php

namespace App\Services\Auth;

use App\Enums\AuditEventEnum;
use App\Enums\OtpPurposeEnum;
use App\Enums\UserTypeEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\Customer;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use App\Services\Otp\OtpService;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Support\Timebox;
use Laravel\Sanctum\NewAccessToken;

/**
 * Signs admins and customers in and out. With MFA, the password only earns a limited token; the
 * emailed code turns it into a full one.
 */
class AuthService extends BaseService
{
    /** Ability of a finished sign-in. */
    public const FULL_ACCESS = '*';

    /** Ability of the token handed out while the MFA code is outstanding. */
    public const MFA_ONLY = 'mfa:verify';

    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly LoginLockout $lockout,
        private readonly OtpService $otpService,
        private readonly Hasher $hasher,
        private readonly Timebox $timebox,
    ) {}

    /**
     * @param  array{email: string, password: string}  $credentials
     * @return array{account: Admin|Customer, token: NewAccessToken}
     */
    public function login(UserTypeEnum $userType, array $credentials, ?string $ip = null): array
    {
        $this->lockout->ensureNotLocked($userType, $credentials['email']);

        $account = $this->verifyCredentials($userType, $credentials);

        // Safe to be specific here: the caller has just proved they know the password.
        if (! $account->status->canAuthenticate()) {
            $this->auditLogService->record(AuditEventEnum::LOGIN_FAILED, $account, metadata: ['reason' => 'account_not_active']);

            throw new ApiException('This account is not active. Please contact support.', 403);
        }

        if ($account->requiresMfa()) {
            return ['account' => $account, 'token' => $this->startMfa($account)];
        }

        return $this->completeLogin($account, $ip);
    }

    /**
     * Swaps the limited token for a full one. Called by OtpService once the sign-in code has been
     * accepted; it does not check a code itself, so never call it from anywhere else.
     *
     * @return array{account: Admin|Customer, token: NewAccessToken}
     */
    public function completeMfa(Admin|Customer $account, ?string $ip = null): array
    {
        $account->currentAccessToken()->delete();

        return $this->completeLogin($account, $ip);
    }

    /**
     * Ends the current session only.
     */
    public function logout(Admin|Customer $account): void
    {
        $this->transaction(function () use ($account): void {
            $account->currentAccessToken()->delete();
            $this->auditLogService->record(AuditEventEnum::LOGGED_OUT, $account, actor: $account);
        });
    }

    private function startMfa(Admin|Customer $account): NewAccessToken
    {
        $this->otpService->send($account, OtpPurposeEnum::LOGIN);

        return $account->createToken(
            'mfa',
            [self::MFA_ONLY],
            now()->addMinutes((int) config('auth.mfa.pending_lifetime'))
        );
    }

    /**
     * @return array{account: Admin|Customer, token: NewAccessToken}
     */
    private function completeLogin(Admin|Customer $account, ?string $ip): array
    {
        $userType = UserTypeEnum::forAccount($account);
        $this->lockout->clear($userType, $account->email);

        $token = $this->transaction(function () use ($userType, $account, $ip): NewAccessToken {
            $account->forceFill(['last_login_at' => now(), 'last_login_ip' => $ip])->save();
            $this->auditLogService->record(AuditEventEnum::LOGIN_SUCCEEDED, $account, actor: $account);

            return $account->createToken(
                'login',
                [self::FULL_ACCESS],
                now()->addMinutes((int) config("auth.tokens.{$userType->value}.lifetime"))
            );
        });

        if ($account instanceof Admin) {
            $account->load('roles');
        }

        return ['account' => $account, 'token' => $token];
    }

    /**
     * Counts the failure for any email, but audits it only when there is an account to audit.
     */
    private function recordFailure(UserTypeEnum $userType, string $email, Admin|Customer|null $account): void
    {
        $isNowLocked = $this->lockout->recordFailure($userType, $email);

        if ($account === null) {
            return;
        }

        $this->auditLogService->record(AuditEventEnum::LOGIN_FAILED, $account);

        if ($isNowLocked) {
            $this->auditLogService->record(AuditEventEnum::LOGIN_LOCKED, $account);
        }
    }

    /**
     * An unknown email and a wrong password give the same error after the same time, so neither
     * reveals which emails have an account.
     *
     * @param  array{email: string, password: string}  $credentials
     */
    private function verifyCredentials(UserTypeEnum $userType, array $credentials): Admin|Customer
    {
        return $this->timebox->call(function (Timebox $timebox) use ($userType, $credentials): Admin|Customer {
            $account = $userType->model()::query()->where('email', $credentials['email'])->first();

            if ($account !== null && $this->hasher->check($credentials['password'], $account->password)) {
                $timebox->returnEarly();

                return $account;
            }

            $this->recordFailure($userType, $credentials['email'], $account);

            throw new ApiException('The email or password is incorrect.', 401);
        }, (int) config('auth.timebox_duration'));
    }
}
