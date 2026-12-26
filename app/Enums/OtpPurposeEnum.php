<?php

namespace App\Enums;

use App\Models\Admin;
use App\Models\Customer;
use App\Services\Auth\AuthService;
use App\Enums\Concerns\HasEnumHelpers;
use App\Http\Resources\Auth\AccessTokenResource;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * What a one-time code may be used for. A code issued for one purpose never works for another.
 *
 * Everything specific to a purpose is here: to add one, add a case and a line in each method.
 */
enum OtpPurposeEnum: string
{
    use HasEnumHelpers;

    case LOGIN = 'login';

    public function label(): string
    {
        return match ($this) {
            self::LOGIN => 'Sign in',
        };
    }

    /**
     * Wording of the email that carries the code.
     *
     * @return array{subject: string, instruction: string, warning: string}
     */
    public function emailContent(): array
    {
        return match ($this) {
            self::LOGIN => [
                'subject' => 'Your sign-in code',
                'instruction' => 'Use this code to finish signing in:',
                'warning' => 'If you are not signing in, someone else knows your password. Change it now.',
            ],
        };
    }

    /**
     * Rules for the `metadata` that says what a code is for, keyed without the `metadata.` prefix.
     * The client sends it when requesting a code and again when verifying; the code only works if
     * both are the same. Make a key that identifies a record `required`, or codes can be requested
     * without it. Keys without a rule are dropped.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function metadataRules(): array
    {
        return match ($this) {
            self::LOGIN => [],
        };
    }

    /**
     * Finishes the operation the code was for; called by OtpService once the code is accepted.
     * Return null when a correct code is all the purpose needs. The code is used up by now, so if
     * this fails the user needs a new one.
     *
     * @param  array<string, mixed>  $metadata  Validated client metadata, plus `ip` set by the server.
     */
    public function complete(Admin|Customer $account, array $metadata = []): mixed
    {
        return match ($this) {
            self::LOGIN => app(AuthService::class)->completeMfa($account, $metadata['ip'] ?? null),
        };
    }

    public function successMessage(): string
    {
        return match ($this) {
            self::LOGIN => 'Signed in',
        };
    }

    /**
     * Shapes what complete() returned for the API reply; null for no data.
     */
    public function toResource(mixed $result): ?JsonResource
    {
        return match ($this) {
            self::LOGIN => new AccessTokenResource($result),
        };
    }

    /**
     * Codes that are part of signing in belong to the limited pre-MFA token; every other purpose
     * needs a finished sign-in.
     */
    public function isPartOfSignIn(): bool
    {
        return $this === self::LOGIN;
    }
}
