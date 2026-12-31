<?php

namespace App\Services\Content;

use App\Enums\PublishableTypeEnum;
use App\Enums\SectionFieldTypeEnum;
use App\Http\Resources\Media\FileResource;
use App\Models\ArticleCategory;
use App\Models\ContentVersion;
use App\Models\Media;
use App\Models\SectionType;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Turns a stored version into what the website renders: media ids become files, references become
 * a card of the content: its address, title, summary and cover image. Every defined field is always
 * present, so the frontend never checks for missing keys: an empty list is [], an unset boolean is
 * false, anything else is null.
 *
 * Something that is gone or not published resolves to null, and is left out of lists.
 *
 * @phpstan-import-type Field from SectionType
 */
class SectionResolver
{
    /**
     * What resolve() reads. Eager load these on the versions when resolving several.
     *
     * @return array<int, string>
     */
    public static function relations(): array
    {
        return ['media', 'sectionTypes', 'articleCategories', ...array_map(fn (PublishableTypeEnum $type): string => "{$type->relation()}.publishedVersion.coverImage", PublishableTypeEnum::linkable())];
    }

    /**
     * @return array{title: string, summary: string|null, cover_image: FileResource|null, document: FileResource|null, seo: array<string, mixed>, sections: array<int, array{id: string, type: string, data: array<string, mixed>}>}
     */
    public function resolve(ContentVersion $version): array
    {
        $version->loadMissing(self::relations());

        $types = $version->sectionTypes->keyBy('key');
        $media = $version->media->keyBy('uuid');
        $references = $version->articleCategories->mapWithKeys(fn (ArticleCategory $category): array => ["category:{$category->uuid}" => [
            'id' => $category->uuid,
            'name' => $category->name,
            'slug' => $category->slug,
        ]])->toBase();

        foreach (PublishableTypeEnum::linkable() as $type) {
            foreach ($version->{$type->relation()} as $content) {
                if ($content->publishedVersion !== null) {
                    $references->put("{$type->value}:{$content->uuid}", [
                        'type' => $type->value,
                        'id' => $content->uuid,
                        'slug' => $content->slug,
                        'title' => $content->publishedVersion->title,
                        'summary' => $content->publishedVersion->summary,
                        'cover_image' => self::file($content->publishedVersion->coverImage),
                    ]);
                }
            }
        }

        return [
            'title' => $version->title,
            'summary' => $version->summary,
            'cover_image' => self::file($media->get($version->cover_image_id ?? '')),
            'document' => $version->is_downloadable ? self::file($media->get($version->document_id ?? '')) : null,
            'seo' => [
                'title' => $version->seo['title'] ?? $version->title,
                'description' => $version->seo['description'] ?? $version->summary,
                'image' => self::file($media->get($version->seo['image_id'] ?? $version->cover_image_id ?? '')),
                'is_indexable' => $version->seo['is_indexable'] ?? true,
            ],
            'sections' => collect($version->sections)
                ->filter(fn (array $section): bool => $types->has($section['type']))
                ->map(fn (array $section): array => [
                    'id' => $section['id'],
                    'type' => $section['type'],
                    'data' => $this->fields($types->get($section['type'])->fields, $section['data'], $media, $references),
                ])
                ->values()->all(),
        ];
    }

    /**
     * @param  array<int, Field>  $fields
     * @param  array<string, mixed>  $data
     * @param  Collection<string, Media>  $media
     * @param  Collection<string, array<string, mixed>>  $references
     * @return array<string, mixed>
     */
    private function fields(array $fields, array $data, Collection $media, Collection $references): array
    {
        $resolved = [];

        foreach ($fields as $field) {
            $type = SectionFieldTypeEnum::from($field['type']);
            $value = $data[$field['key']] ?? null;

            $one = fn (mixed $value): mixed => $value === null ? null : match ($type) {
                SectionFieldTypeEnum::MEDIA => self::file($media->get($value)),
                SectionFieldTypeEnum::REFERENCE => $references->get("{$value['type']}:{$value['id']}"),
                SectionFieldTypeEnum::LINK => [
                    ...$value,
                    // Without the summary and image: menus are all links and need neither.
                    'reference' => $value['reference'] === null || ! $references->has($key = "{$value['reference']['type']}:{$value['reference']['id']}")
                        ? null
                        : Arr::only($references->get($key), ['type', 'id', 'slug', 'title']),
                ],
                SectionFieldTypeEnum::ARTICLE_CATEGORY => $references->get("category:{$value}"),
                SectionFieldTypeEnum::REPEATER => $this->fields($field['fields'], $value, $media, $references),
                default => $value,
            };

            $resolved[$field['key']] = match (true) {
                $type === SectionFieldTypeEnum::REPEATER, $field['is_multiple'] ?? false => array_values(array_filter(array_map($one, $value ?? []), fn (mixed $item): bool => $item !== null)),
                $type === SectionFieldTypeEnum::BOOLEAN => (bool) $value,
                default => $one($value),
            };
        }

        return $resolved;
    }

    private static function file(?Media $media): ?FileResource
    {
        return $media === null ? null : new FileResource($media);
    }
}
