<?php

namespace App\Http\Requests\Concerns;

/**
 * For forms anyone may send. `website` is a trap: the frontend hides the field, so only a bot fills
 * it in. Such a form gets the usual answer but is not kept, so the bot learns nothing.
 */
trait GuardsPublicForm
{
    use NormalizesEmail;

    public function isSpam(): bool
    {
        return $this->filled('website');
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function guardRules(): array
    {
        return ['consent' => ['required', 'accepted']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'consent.required' => 'Please agree to how we use your details.',
            'consent.accepted' => 'Please agree to how we use your details.',
            'phone.regex' => 'Enter a valid phone number, digits only with an optional leading +.',
            'country.regex' => 'Enter a two-letter country code, e.g. NG.',
        ];
    }
}
