<?php

namespace App\Services\Content;

use App\Enums\MediaKindEnum;
use App\Enums\PublishableTypeEnum;
use App\Enums\SectionFieldTypeEnum;
use App\Models\ArticleCategory;
use App\Models\Media;
use App\Models\SectionType;
use App\Supports\RichTextSanitizer;
use App\Supports\SafeUrl;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Checks sections against the field definitions of their types, and returns them clean: rich text
 * sanitised, values in their real type, every section with an id. Errors are keyed by the exact
 * place, e.g. `sections.0.data.slides.2.image`.
 *
 * A draft may be incomplete; `$isComplete` also enforces required fields and minimums.
 *
 * @phpstan-import-type Field from SectionType
 */
class SectionValidator
{
    /**
     * @param  array<int, array{id?: string|null, type: string, data?: array<string, mixed>|null}>  $sections
     * @param  array<int, string>  $knownTypes  Types already in the content, allowed even when inactive.
     * @return array<int, array{id: string, type: string, data: array<string, mixed>}>
     *
     * @throws ValidationException
     */
    public function validate(array $sections, bool $isComplete, array $knownTypes = []): array
    {
        $types = SectionType::query()->whereIn('key', array_column($sections, 'type'))->get()->keyBy('key');
        $rules = $labels = $unknown = [];

        foreach ($sections as $index => $section) {
            $type = $types->get($section['type']);
            $isUsable = $type !== null && ($type->is_active || in_array($type->key, $knownTypes, true));
            $rules["sections.{$index}.type"] = [fn (string $attribute, mixed $value, Closure $fail) => $isUsable || $fail("There is no active section type called \"{$value}\".")];

            if ($isUsable) {
                $sections[$index] = [
                    'id' => $section['id'] ?? (string) Str::uuid7(),
                    'type' => $type->key,
                    'data' => $this->sanitize($type->fields, $section['data'] ?? []),
                ];
            }
        }

        $targets = $this->findTargets($sections);

        foreach ($sections as $index => $section) {
            $type = $types->get($section['type']);

            if ($type !== null) {
                $this->addRules($rules, $labels, $unknown, "sections.{$index}.data", $type->fields, $section['data'] ?? [], $isComplete, $targets);
            }
        }

        Validator::make(['sections' => $sections], $rules, [], $labels)
            ->after(function (\Illuminate\Validation\Validator $validator) use ($unknown): void {
                foreach ($unknown as $path) {
                    $validator->errors()->add($path, 'This section type has no such field.');
                }
            })
            ->validate();

        return array_map(fn (array $section): array => [
            ...$section,
            'data' => $this->cast($types->get($section['type'])->fields, $section['data']),
        ], $sections);
    }

    /**
     * Rich text is cleaned before validation, so an editor's empty `<p></p>` counts as empty.
     *
     * @param  array<int, Field>  $fields
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sanitize(array $fields, array $data): array
    {
        foreach ($fields as $field) {
            $value = $data[$field['key']] ?? null;

            if ($field['type'] === SectionFieldTypeEnum::RICH_TEXT->value && is_string($value)) {
                // Refused by the length rule below; parsing it first would only cost time.
                $data[$field['key']] = mb_strlen($value) > config('content.sections.rich_text') ? $value : RichTextSanitizer::sanitize($value);
            }

            if ($field['type'] === SectionFieldTypeEnum::REPEATER->value && is_array($value)) {
                $data[$field['key']] = array_map(fn (mixed $item): mixed => is_array($item) ? $this->sanitize($field['fields'], $item) : $item, $value);
            }
        }

        return $data;
    }

    /**
     * Looks up every file, category and page mentioned anywhere, in one query each.
     *
     * @param  array<int, mixed>  $sections
     * @return Collection<string, string> "media:{uuid}" => kind, "category:{uuid}" and "{publishable type}:{uuid}" => type
     */
    private function findTargets(array $sections): Collection
    {
        $uuids = self::uuidsIn($sections);
        $targets = Media::query()->library()->whereIn('uuid', $uuids)->pluck('kind', 'uuid')
            ->mapWithKeys(fn (MediaKindEnum $kind, string $uuid): array => ["media:{$uuid}" => $kind->value]);

        foreach (ArticleCategory::query()->whereIn('uuid', $uuids)->pluck('uuid') as $uuid) {
            $targets->put("category:{$uuid}", 'category');
        }

        foreach (PublishableTypeEnum::linkable() as $type) {
            foreach ($type->model()::query()->whereIn('uuid', $uuids)->pluck('uuid') as $uuid) {
                $targets->put("{$type->value}:{$uuid}", $type->value);
            }
        }

        return $targets;
    }

    /**
     * @return array<int, string>
     */
    public static function uuidsIn(array $data): array
    {
        return array_values(array_unique(array_filter(Arr::flatten($data), Str::isUuid(...))));
    }

    /**
     * @param  array<string, array<mixed>>  $rules
     * @param  array<string, string>  $labels
     * @param  array<int, string>  $unknown
     * @param  array<int, Field>  $fields
     * @param  array<array-key, mixed>  $data
     * @param  Collection<string, string>  $targets
     */
    private function addRules(array &$rules, array &$labels, array &$unknown, string $path, array $fields, array $data, bool $isComplete, Collection $targets): void
    {
        foreach (array_diff(array_keys($data), array_column($fields, 'key')) as $key) {
            $unknown[] = "{$path}.{$key}";
        }

        foreach ($fields as $field) {
            $at = "{$path}.{$field['key']}";
            $labels[$at] = $field['label'];
            $type = SectionFieldTypeEnum::from($field['type']);
            $presence = $isComplete && $field['is_required'] ? 'required' : 'nullable';
            $items = is_array($data[$field['key']] ?? null) ? $data[$field['key']] : [];

            if ($type !== SectionFieldTypeEnum::REPEATER && ! ($field['is_multiple'] ?? false)) {
                $rules[$at] = [$presence, ...$this->valueRules($type, $field, $isComplete, $targets)];

                if ($type === SectionFieldTypeEnum::LINK) {
                    $rules["{$at}.label"] = ['nullable', 'string', 'max:255'];
                    $rules["{$at}.url"] = ['nullable', 'string', 'max:2048', $this->isSafeUrl(...)];
                    $rules["{$at}.reference"] = ['nullable', 'array', $this->pointsTo(array_column(PublishableTypeEnum::linkable(), 'value'), $targets)];
                    $rules["{$at}.opens_in_new_tab"] = ['nullable', 'boolean'];
                    $labels += ["{$at}.label" => "{$field['label']} label", "{$at}.url" => "{$field['label']} address", "{$at}.reference" => "{$field['label']} page"];
                }

                continue;
            }

            $rules[$at] = [
                $presence, 'array', 'list',
                'max:'.($field['max_items'] ?? config('content.sections.items')),
                ...($isComplete && isset($field['min_items']) ? ["min:{$field['min_items']}"] : []),
            ];

            foreach ($items as $index => $item) {
                $labels["{$at}.{$index}"] = $field['label'];
                $rules["{$at}.{$index}"] = $type === SectionFieldTypeEnum::REPEATER
                    ? ['array']
                    : ['required', ...$this->valueRules($type, $field, $isComplete, $targets)];

                if ($type === SectionFieldTypeEnum::REPEATER && is_array($item)) {
                    $this->addRules($rules, $labels, $unknown, "{$at}.{$index}", $field['fields'], $item, $isComplete, $targets);
                }
            }
        }
    }

    /**
     * @param  Field  $field
     * @param  Collection<string, string>  $targets
     * @return array<int, ValidationRule|Closure|\Stringable|string>
     */
    private function valueRules(SectionFieldTypeEnum $type, array $field, bool $isComplete, Collection $targets): array
    {
        return match ($type) {
            SectionFieldTypeEnum::TEXT => [
                'string',
                'max:'.($field['max'] ?? config('content.sections.text')),
                ...($isComplete && isset($field['min']) ? ["min:{$field['min']}"] : []),
            ],
            SectionFieldTypeEnum::RICH_TEXT => ['string', 'max:'.($field['max'] ?? config('content.sections.rich_text'))],
            SectionFieldTypeEnum::NUMBER => [
                'numeric',
                ...(isset($field['min']) ? ["min:{$field['min']}"] : []),
                ...(isset($field['max']) ? ["max:{$field['max']}"] : []),
            ],
            SectionFieldTypeEnum::BOOLEAN => ['boolean'],
            SectionFieldTypeEnum::SELECT => ['string', Rule::in(array_column($field['choices'], 'value'))],
            SectionFieldTypeEnum::DATE => ['date_format:Y-m-d'],
            SectionFieldTypeEnum::LINK => ['array:label,url,reference,opens_in_new_tab', $this->hasOneDestination($isComplete)],
            SectionFieldTypeEnum::MEDIA => [$this->isMediaOf($field['kinds'], $targets)],
            SectionFieldTypeEnum::REFERENCE => [$this->pointsTo($field['reference_types'], $targets)],
            SectionFieldTypeEnum::ARTICLE_CATEGORY => [fn (string $attribute, mixed $value, Closure $fail) => (is_string($value) && $targets->has("category:{$value}")) || $fail('The :attribute must be the id of an existing article category.')],
            SectionFieldTypeEnum::REPEATER => ['array'],
        };
    }

    private function isSafeUrl(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! SafeUrl::isAllowed($value)) {
            $fail('Enter a full address (https://…), a path (/about), an email (mailto:…) or a phone number (tel:…).');
        }
    }

    private function hasOneDestination(bool $isComplete): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($isComplete): void {
            $count = (int) filled($value['url'] ?? null) + (int) filled($value['reference'] ?? null);

            if ($count > 1 || ($isComplete && $count === 0)) {
                $fail('Give the :attribute either an address or a page.');
            }
        };
    }

    /**
     * @param  array<int, string>  $kinds
     * @param  Collection<string, string>  $targets
     */
    private function isMediaOf(array $kinds, Collection $targets): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($kinds, $targets): void {
            $kind = is_string($value) ? $targets->get("media:{$value}") : null;

            if (! in_array($kind, $kinds, true)) {
                $fail($kind === null ? 'The :attribute file does not exist.' : 'The :attribute must be: '.implode(', ', $kinds).'.');
            }
        };
    }

    /**
     * @param  array<int, string>  $types
     * @param  Collection<string, string>  $targets
     */
    private function pointsTo(array $types, Collection $targets): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($types, $targets): void {
            $type = is_array($value) ? ($value['type'] ?? null) : null;
            $id = is_array($value) ? ($value['id'] ?? null) : null;

            if (! is_string($id) || ! in_array($type, $types, true) || ! $targets->has("{$type}:{$id}")) {
                $fail('The :attribute must be existing content: {"type": "'.implode('|', $types).'", "id": "…"}.');
            }
        };
    }

    /**
     * Stored values: JSON numbers and booleans, and only the keys the definition has.
     *
     * @param  array<int, Field>  $fields
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function cast(array $fields, array $data): array
    {
        $clean = [];

        foreach ($fields as $field) {
            $value = $data[$field['key']] ?? null;

            $clean[$field['key']] = $value === null ? null : match (SectionFieldTypeEnum::from($field['type'])) {
                SectionFieldTypeEnum::NUMBER => $value + 0,
                SectionFieldTypeEnum::BOOLEAN => (bool) $value,
                SectionFieldTypeEnum::LINK => [
                    'label' => $value['label'] ?? null,
                    'url' => $value['url'] ?? null,
                    'reference' => filled($value['reference'] ?? null) ? Arr::only($value['reference'], ['type', 'id']) : null,
                    'opens_in_new_tab' => (bool) ($value['opens_in_new_tab'] ?? false),
                ],
                SectionFieldTypeEnum::REFERENCE => ($field['is_multiple'] ?? false)
                    ? array_map(fn (array $item): array => Arr::only($item, ['type', 'id']), $value)
                    : Arr::only($value, ['type', 'id']),
                SectionFieldTypeEnum::REPEATER => array_map(fn (array $item): array => $this->cast($field['fields'], $item), $value),
                default => $value,
            };
        }

        return $clean;
    }
}
