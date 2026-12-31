<?php

namespace App\Http\Requests\Concerns;

use App\Enums\MediaKindEnum;
use App\Models\Media;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\Rule;

/**
 * The content every Publishable takes when it is saved. Only the outline of the sections is checked
 * here; SectionValidator checks `data` against the section types.
 */
trait ValidatesContent
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function contentRules(): array
    {
        return [
            'summary' => ['sometimes', 'nullable', 'string', 'max:500'],
            'cover_image_id' => ['sometimes', 'nullable', 'uuid', $this->isInLibrary(MediaKindEnum::IMAGE)],
            'document_id' => ['sometimes', 'nullable', 'uuid', $this->isInLibrary(MediaKindEnum::DOCUMENT)],
            'is_downloadable' => ['sometimes', 'required', 'boolean'],
            'seo' => ['sometimes', 'nullable', 'array'],
            'seo.title' => ['nullable', 'string', 'max:255'],
            'seo.description' => ['nullable', 'string', 'max:500'],
            'seo.image_id' => ['nullable', 'uuid', $this->isInLibrary(MediaKindEnum::IMAGE)],
            'seo.is_indexable' => ['boolean'],
            ...$this->sectionRules(),
        ];
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function sectionRules(): array
    {
        return [
            'sections' => ['sometimes', 'array', 'list', 'max:'.config('content.sections.per_page')],
            'sections.*' => ['array'],
            'sections.*.id' => ['nullable', 'uuid', 'distinct'],
            'sections.*.type' => ['required', 'string', 'max:50'],
            'sections.*.data' => ['nullable', 'array'],
        ];
    }

    /**
     * @return array<int, ValidationRule|string>
     */
    protected function slugRules(string $table, mixed $current): array
    {
        return ['string', 'max:150', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique($table, 'slug')->ignore($current)];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['slug.regex' => 'The slug may only have lowercase letters, numbers and single hyphens, e.g. "about-us".'];
    }

    private function isInLibrary(MediaKindEnum $kind): \Stringable
    {
        return Rule::exists('media', 'uuid')->where(fn (Builder $query) => $query->where('kind', $kind->value)->whereIn('id', Media::query()->library()->select('id')));
    }
}
