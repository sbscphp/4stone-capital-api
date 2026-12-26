<?php

namespace App\Services\Otp;

use App\Enums\AuditEventEnum;
use App\Enums\OtpPurposeEnum;
use App\Enums\UserTypeEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\OneTimePassword;
use App\Notifications\Auth\OneTimePasswordNotification;
use App\Services\AuditLog\AuditLogService;
use App\Services\Auth\AuthService;
use App\Services\Auth\LoginLockout;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

/**
 * Sends and checks emailed one-time codes, and hands over to the operation each code protects.
 */
class OtpService extends BaseService
{
    private const COOLDOWN_MESSAGE = 'A code was sent moments ago. Please wait a minute before asking for another.';

    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly LoginLockout $lockout,
    ) {}

    /**
     * Emails a new code, replacing any earlier one. Within the resend cooldown nothing is sent and
     * the earlier code keeps working, so repeated requests cannot flood an inbox.
     *
     * @param  array<string, mixed>  $metadata  What the code is for; it only works with the same metadata.
     * @return bool Whether a new code was sent.
     */
    public function send(Admin|Customer $account, OtpPurposeEnum $purpose, array $metadata = []): bool
    {
        $current = $this->query($account, $purpose)->first();

        if ($current !== null && $current->resendAvailableAt()->isFuture()) {
            return false;
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $this->transaction(function () use ($account, $purpose, $code, $metadata): void {
            OneTimePassword::query()->updateOrCreate(
                ['account_type' => $account->getMorphClass(), 'account_id' => $account->getKey(), 'purpose' => $purpose],
                [
                    'code_hash' => $this->hash($code),
                    'metadata_hash' => $this->hashMetadata($metadata),
                    'attempts' => 0,
                    'sent_at' => now(),
                    'expires_at' => now()->addMinutes((int) config('auth.otp.expire')),
                ],
            );
            $this->auditLogService->record(AuditEventEnum::OTP_SENT, $account, metadata: ['purpose' => $purpose->value]);
        });

        $account->notify(new OneTimePasswordNotification($code, $purpose));

        return true;
    }

    /**
     * Starts an operation that needs a code. Safe to repeat: within the resend cooldown it returns
     * the code already on its way, unless that code was requested for something else.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function generate(Admin|Customer $account, OtpPurposeEnum $purpose, array $metadata = []): OneTimePassword
    {
        $this->ensureAllowed($account, $purpose);
        $isSent = $this->send($account, $purpose, $metadata);
        $otp = $this->query($account, $purpose)->firstOrFail();

        if (! $isSent && ! hash_equals($otp->metadata_hash, $this->hashMetadata($metadata))) {
            throw new ApiException(self::COOLDOWN_MESSAGE, 429);
        }

        return $otp;
    }

    /**
     * Sends another code because the user asked for one.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function resend(Admin|Customer $account, OtpPurposeEnum $purpose, array $metadata = []): OneTimePassword
    {
        $this->ensureAllowed($account, $purpose);

        if (! $this->send($account, $purpose, $metadata)) {
            throw new ApiException(self::COOLDOWN_MESSAGE, 429);
        }

        return $this->query($account, $purpose)->firstOrFail();
    }

    /**
     * Checks a code, then completes the operation it was for.
     *
     * @param  array<string, mixed>  $metadata  Must equal what the code was requested with. Passed on to
     *                                          OtpPurposeEnum::complete(), together with the ip.
     * @return mixed What OtpPurposeEnum::complete() returns.
     */
    public function verify(
        Admin|Customer $account,
        OtpPurposeEnum $purpose,
        #[\SensitiveParameter] string $code,
        array $metadata = [],
        ?string $ip = null
    ): mixed {
        $this->ensureAllowed($account, $purpose);

        if (! $this->consume($account, $purpose, $code, $metadata)) {
            $this->recordFailure($account, $purpose);

            throw new ApiException('This code is incorrect or has expired.', 422);
        }

        return $purpose->complete($account, [...$metadata, 'ip' => $ip]);
    }

    /**
     * Sign-in codes need the limited pre-MFA token, all others a finished sign-in.
     */
    private function ensureAllowed(Admin|Customer $account, OtpPurposeEnum $purpose): void
    {
        if ($purpose->isPartOfSignIn() === $account->tokenCan(AuthService::FULL_ACCESS)) {
            throw new ApiException('This code cannot be used at this stage of signing in.', 403);
        }

        if ($purpose->isPartOfSignIn()) {
            $this->lockout->ensureNotLocked(UserTypeEnum::forAccount($account), $account->email);
        }
    }

    /**
     * Wrong sign-in codes count towards the same lockout as wrong passwords, so asking for new
     * codes does not buy more guesses.
     */
    private function recordFailure(Admin|Customer $account, OtpPurposeEnum $purpose): void
    {
        $this->auditLogService->record(AuditEventEnum::OTP_FAILED, $account, metadata: ['purpose' => $purpose->value]);

        if ($purpose->isPartOfSignIn() && $this->lockout->recordFailure(UserTypeEnum::forAccount($account), $account->email)) {
            $this->auditLogService->record(AuditEventEnum::LOGIN_LOCKED, $account);
        }
    }

    /**
     * Uses up a code. The row is locked so parallel guesses are counted one by one and a correct
     * code works only once. Wrong metadata counts as a wrong guess.
     *
     * @param  array<string, mixed>  $metadata
     */
    private function consume(
        Admin|Customer $account,
        OtpPurposeEnum $purpose,
        #[\SensitiveParameter] string $code,
        array $metadata
    ): bool {
        return $this->transaction(function () use ($account, $purpose, $code, $metadata): bool {
            $current = $this->query($account, $purpose)->lockForUpdate()->first();

            if ($current === null || $current->expires_at->isPast() || $current->attempts >= (int) config('auth.otp.max_attempts')) {
                return false;
            }

            $isMatch = hash_equals($current->code_hash, $this->hash($code))
                && hash_equals($current->metadata_hash, $this->hashMetadata($metadata));

            if (! $isMatch) {
                $current->increment('attempts');

                return false;
            }

            return (bool) $current->delete();
        });
    }

    /**
     * @return Builder<OneTimePassword>
     */
    private function query(Admin|Customer $account, OtpPurposeEnum $purpose): Builder
    {
        return OneTimePassword::query()
            ->where('account_type', $account->getMorphClass())
            ->where('account_id', $account->getKey())
            ->where('purpose', $purpose);
    }

    /**
     * Keyed, because a plain hash of six digits is reversed in no time if the table leaks.
     */
    private function hash(#[\SensitiveParameter] string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }

    /**
     * The same for any key order, so clients need not send keys in a fixed order.
     *
     * @param  array<string, mixed>  $metadata
     */
    private function hashMetadata(array $metadata): string
    {
        return $this->hash(json_encode(Arr::sortRecursive($metadata), JSON_THROW_ON_ERROR));
    }
}
