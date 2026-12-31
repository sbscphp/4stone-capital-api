<?php

namespace App\Models;

use App\Models\Concerns\FlushesPublicContent;
use Database\Factories\SectionTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * A kind of section, e.g. `hero`. An inactive type cannot be added to content any more, but content
 * that already has it keeps working.
 *
 * @phpstan-type Field array{key: string, type: string, label: string, help: string|null, is_required: bool, is_multiple?: bool, is_multiline?: bool, min?: int|float, max?: int|float, min_items?: int, max_items?: int, choices?: array<int, array{value: string, label: string}>, kinds?: array<int, string>, reference_types?: array<int, string>, fields?: array<int, array<string, mixed>>}
 */
#[Fillable(['key', 'name', 'description', 'fields', 'is_active'])]
#[Hidden(['id'])]
#[RouteKey('uuid')]
class SectionType extends Model
{
    /** @use HasFactory<SectionTypeFactory> */
    use FlushesPublicContent, HasFactory, HasUuids;

    /**
     * Mirrors the column default, so a new type has a value before it is reloaded.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['is_active' => true];

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['fields' => 'array', 'is_active' => 'boolean'];
    }

    public function contentVersions(): MorphToMany
    {
        return $this->morphToMany(ContentVersion::class, 'usable', 'content_usages');
    }
}
