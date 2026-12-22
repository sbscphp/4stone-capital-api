<?php

namespace App\Supports;

use Illuminate\Support\Str;

/**
 * Masks secrets and sensitive personal data before anything is persisted or logged (audit rows,
 * stored gateway responses, integration logs). Matching is on key names, at any depth.
 */
final class Redactor
{
    public const MASK = '[REDACTED]';

    /**
     * Whole words (snake_case segments of a key) that mark it sensitive: `authorization_code`,
     * `card_token` and `customerPin` match; `shipping` and `company` do not.
     */
    private const SENSITIVE_WORDS = [
        'password', 'secret', 'token', 'authorization', 'signature', 'cvv', 'cvc', 'pin',
        'otp', 'pan', 'bvn', 'nin', 'passcode',
    ];

    /**
     * Multi-word key fragments that are sensitive as a whole.
     */
    private const SENSITIVE_PHRASES = ['api_key', 'card_number', 'two_factor', 'private_key'];

    /**
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    public static function redact(array $data): array
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && self::isSensitive($key)) {
                $data[$key] = self::MASK;
            } elseif (is_array($value)) {
                $data[$key] = self::redact($value);
            }
        }

        return $data;
    }

    private static function isSensitive(string $key): bool
    {
        $key = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(Str::snake($key))), '_');

        if (array_intersect(explode('_', $key), self::SENSITIVE_WORDS) !== []) {
            return true;
        }

        return Str::contains($key, self::SENSITIVE_PHRASES);
    }
}
