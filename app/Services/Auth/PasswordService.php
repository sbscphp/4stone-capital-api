<?php

namespace App\Services\Auth;

use App\Enums\AccountStatusEnum;
use App\Enums\AuditEventEnum;
use App\Enums\UserTypeEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\Customer;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Contracts\Auth\PasswordBrokerFactory;

/**
 * Forgotten-password resets and signed-in password changes, for admins and customers.
 */
class PasswordService extends BaseService
{
    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly LoginLockout $lockout,
        private readonly PasswordBrokerFactory $brokers,
    ) {}

    /**
     * Returns nothing on purpose: the caller must answer the same whether or not a link was sent.
     */
    public function sendResetLink(UserTypeEnum $userType, string $email): void
    {
        $this->brokers->broker($userType->passwordBroker())->sendResetLink(
            ['email' => $email, 'status' => AccountStatusEnum::ACTIVE->value],
            function (Admin|Customer $account, #[\SensitiveParameter] string $token): void {
                $this->auditLogService->record(AuditEventEnum::PASSWORD_RESET_REQUESTED, $account);
                $account->sendPasswordResetNotification($token);
            },
        );
    }

    /**
     * @param  array{email: string, token: string, password: string}  $data
     */
    public function reset(UserTypeEnum $userType, #[\SensitiveParameter] array $data): void
    {
        $status = $this->brokers->broker($userType->passwordBroker())->reset(
            [...$data, 'status' => AccountStatusEnum::ACTIVE->value],
            fn (Admin|Customer $account, #[\SensitiveParameter] string $password) => $this->transaction(function () use ($account, $password): void {
                $account->update(['password' => $password]);
                $account->tokens()->delete();
                $this->auditLogService->record(AuditEventEnum::PASSWORD_RESET, $account, actor: $account);
            }),
        );

        if ($status !== PasswordBroker::PASSWORD_RESET) {
            throw new ApiException('This password reset link is invalid or has expired.', 422);
        }

        $this->lockout->clear($userType, $data['email']);
    }

    /**
     * Signs out every other session and cancels any reset link still in the account's inbox.
     */
    public function change(Admin|Customer $account, #[\SensitiveParameter] string $password): void
    {
        $this->transaction(function () use ($account, $password): void {
            $account->update(['password' => $password]);
            $account->tokens()->whereKeyNot($account->currentAccessToken()->getKey())->delete();
            $this->brokers->broker(UserTypeEnum::forAccount($account)->passwordBroker())->deleteToken($account);
            $this->auditLogService->record(AuditEventEnum::PASSWORD_CHANGED, $account, actor: $account);
        });
    }
}
