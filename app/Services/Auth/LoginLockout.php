<?php

namespace App\Services\Auth;

use App\Enums\UserTypeEnum;
use App\Exceptions\ApiException;
use Illuminate\Cache\RateLimiter;

/**
 * Counts failed sign-ins per user type and email, whatever IP they come from. Emails without an
 * account are counted too, so being locked out says nothing about whether the account exists.
 */
class LoginLockout
{
    public function __construct(private readonly RateLimiter $limiter) {}

    public function ensureNotLocked(UserTypeEnum $userType, string $email): void
    {
        if ($this->isLocked($userType, $email)) {
            throw new ApiException('Too many failed sign-in attempts. Please try again later or reset your password.', 429);
        }
    }

    private function isLocked(UserTypeEnum $userType, string $email): bool
    {
        return $this->limiter->tooManyAttempts($this->key($userType, $email), $this->maxAttempts());
    }

    /**
     * @return bool Whether this failure is the one that locked the account.
     */
    public function recordFailure(UserTypeEnum $userType, string $email): bool
    {
        return $this->limiter->hit($this->key($userType, $email), (int) config('auth.lockout.minutes') * 60) === $this->maxAttempts();
    }

    public function clear(UserTypeEnum $userType, string $email): void
    {
        $this->limiter->clear($this->key($userType, $email));
    }

    private function maxAttempts(): int
    {
        return (int) config('auth.lockout.max_attempts');
    }

    private function key(UserTypeEnum $userType, string $email): string
    {
        return 'login-lockout:'.$userType->value.':'.hash('sha256', mb_strtolower($email));
    }
}
