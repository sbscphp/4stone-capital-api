<?php

namespace App\Http\Requests\SystemSetting;

use App\Enums\SystemSettingEnum;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSystemSettingRequest extends FormRequest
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
        return [
            'settings' => ['required', 'array:'.implode(',', SystemSettingEnum::values())],
            ...collect(SystemSettingEnum::cases())
                ->mapWithKeys(fn (SystemSettingEnum $setting): array => ["settings.{$setting->value}" => ['sometimes', 'required', ...$setting->rules()]])
                ->all(),
        ];
    }

    /**
     * The `boolean` rule takes true, false, 1, 0, "1" and "0"; this adds "true" and "false".
     * Anything else is left as sent, so it fails validation instead of counting as false.
     */
    protected function prepareForValidation(): void
    {
        $settings = $this->input('settings');

        if (! is_array($settings)) {
            return;
        }

        foreach (SystemSettingEnum::cases() as $setting) {
            $value = $settings[$setting->value] ?? null;

            if ($setting->type() === 'boolean' && is_string($value)) {
                $settings[$setting->value] = match (strtolower(trim($value))) {
                    'true' => true,
                    'false' => false,
                    default => $value,
                };
            }
        }

        $this->merge(['settings' => $settings]);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return collect(SystemSettingEnum::cases())
            ->mapWithKeys(fn (SystemSettingEnum $setting): array => ["settings.{$setting->value}" => $setting->label()])
            ->all();
    }
}
