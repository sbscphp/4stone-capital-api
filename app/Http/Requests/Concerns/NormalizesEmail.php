<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Support\Str;

/**
 * Trims and lower-cases the `email` input, so lookups and lockout counters treat every spelling
 * of an address as the same account.
 */
trait NormalizesEmail
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }
}
