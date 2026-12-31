<?php

namespace App\Http\Requests\Media\Concerns;

/**
 * `context` is a label the client chooses, e.g. `onboarding` or `support_ticket`. New ones need no
 * code. It only files and filters; it never decides who may see a file.
 */
trait DescribesMedia
{
    /**
     * @return array<int, string>
     */
    protected function contextRules(): array
    {
        return ['string', 'max:50', 'regex:/^[a-z][a-z0-9_]*$/D'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['context.regex' => 'The context may only have lowercase letters, numbers and underscores, and must start with a letter.'];
    }
}
