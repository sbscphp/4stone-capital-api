<?php

namespace App\Http\Requests\Content;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class PublishContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return ['publish_at' => ['nullable', 'date', 'after:now']];
    }

    /**
     * In the app's timezone: the database keeps no offset, so "10:00+01:00" must become 09:00 UTC.
     */
    public function publishAt(): ?Carbon
    {
        $date = $this->validated('publish_at');

        return $date === null ? null : Carbon::parse($date)->setTimezone(config('app.timezone'));
    }
}
