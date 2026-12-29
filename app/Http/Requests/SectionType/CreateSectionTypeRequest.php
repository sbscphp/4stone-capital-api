<?php

namespace App\Http\Requests\SectionType;

use App\Enums\MediaKindEnum;
use App\Enums\PublishableTypeEnum;
use App\Enums\SectionFieldTypeEnum;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateSectionTypeRequest extends FormRequest
{
    private const KEY_FORMAT = 'regex:/^[a-z][a-z0-9_]*$/';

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
            'key' => ['required', 'string', 'max:50', self::KEY_FORMAT, Rule::unique('section_types', 'key')],
            ...$this->detailRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['regex' => 'The :attribute may only have lowercase letters, numbers and underscores, and must start with a letter.'];
    }

    /**
     * Everything but the key, which never changes.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function detailRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
            ...$this->fieldRules('fields', $this->input('fields'), 1),
        ];
    }

    /**
     * Written out per field, because the settings a field may have depend on its type and a repeater
     * has fields of its own.
     *
     * @return array<string, array<mixed>>
     */
    private function fieldRules(string $path, mixed $fields, int $depth): array
    {
        $rules = [$path => ['required', 'array', 'list', 'min:1', 'max:'.config('content.sections.fields'), $this->hasUniqueKeys(...)]];

        foreach (is_array($fields) ? $fields : [] as $index => $field) {
            $at = "{$path}.{$index}";
            $type = is_array($field) && is_string($field['type'] ?? null) ? SectionFieldTypeEnum::tryFrom($field['type']) : null;

            $rules += [
                $at => ['array'],
                "{$at}.key" => ['required', 'string', 'max:50', self::KEY_FORMAT],
                "{$at}.type" => ['required', 'string', Rule::enum(SectionFieldTypeEnum::class)],
                "{$at}.label" => ['required', 'string', 'max:100'],
                "{$at}.help" => ['nullable', 'string', 'max:255'],
                "{$at}.is_required" => ['boolean'],
            ];

            foreach ($type?->settings() ?? [] as $setting) {
                if ($setting !== 'fields') {
                    $rules += $this->settingRules($at, $setting, $type, $field);
                } elseif ($depth < config('content.sections.depth')) {
                    $rules += $this->fieldRules("{$at}.fields", $field['fields'] ?? null, $depth + 1);
                } else {
                    $rules["{$at}.type"][] = fn (string $attribute, mixed $value, Closure $fail) => $fail('Repeaters are nested too deeply.');
                }
            }
        }

        return $rules;
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, array<mixed>>
     */
    private function settingRules(string $at, string $setting, SectionFieldTypeEnum $type, array $field): array
    {
        $atLeast = fn (string $other): array => is_numeric($field[$other] ?? null) ? ["gte:{$at}.{$other}"] : [];

        return match ($setting) {
            'is_multiple', 'is_multiline' => ["{$at}.{$setting}" => ['boolean']],
            'min' => ["{$at}.min" => $type === SectionFieldTypeEnum::NUMBER ? ['nullable', 'numeric'] : ['nullable', 'integer', 'min:0']],
            'max' => ["{$at}.max" => $type === SectionFieldTypeEnum::NUMBER
                ? ['nullable', 'numeric', ...$atLeast('min')]
                : ['nullable', 'integer', 'min:1', "max:{$this->longest($type)}", ...$atLeast('min')]],
            'min_items' => ["{$at}.min_items" => ['nullable', 'integer', 'min:0', 'max:'.config('content.sections.items')]],
            'max_items' => ["{$at}.max_items" => ['nullable', 'integer', 'min:1', 'max:'.config('content.sections.items'), ...$atLeast('min_items')]],
            'choices' => [
                "{$at}.choices" => ['required', 'array', 'list', 'min:1', 'max:100'],
                "{$at}.choices.*.value" => ['required', 'string', 'max:100', 'distinct'],
                "{$at}.choices.*.label" => ['required', 'string', 'max:100'],
            ],
            'kinds' => [
                "{$at}.kinds" => ['required', 'array', 'list', 'min:1'],
                "{$at}.kinds.*" => ['string', 'distinct', Rule::enum(MediaKindEnum::class)],
            ],
            'reference_types' => [
                "{$at}.reference_types" => ['required', 'array', 'list', 'min:1'],
                "{$at}.reference_types.*" => ['string', 'distinct', Rule::enum(PublishableTypeEnum::class)->only(PublishableTypeEnum::linkable())],
            ],
        };
    }

    private function longest(SectionFieldTypeEnum $type): int
    {
        return config("content.sections.{$type->value}");
    }

    private function hasUniqueKeys(string $attribute, mixed $value, Closure $fail): void
    {
        $keys = array_filter(array_column(is_array($value) ? $value : [], 'key'), is_string(...));

        if ($keys !== array_unique($keys)) {
            $fail('Two fields have the same key.');
        }
    }
}
