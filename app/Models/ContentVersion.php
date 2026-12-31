<?php

namespace App\Models;

use App\Enums\ContentStatusEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;

/**
 * One version of the content of a page or product. It holds ids of media and other content, not copies; SectionResolver
 * turns them into what the website needs. Written only through ContentVersionService.
 */
#[Fillable(['number', 'title', 'summary', 'cover_image_id', 'document_id', 'is_downloadable', 'seo', 'sections', 'status', 'created_by', 'contributor_ids', 'submitted_by', 'submitted_at', 'reviewed_by', 'review_note', 'publish_at', 'published_at'])]
#[Hidden(['id', 'contentable_id', 'created_by', 'submitted_by', 'reviewed_by', 'contributor_ids'])]
#[RouteKey('uuid')]
class ContentVersion extends Model
{
    use HasUuids;

    /**
     * Mirrors the column default, so a new version has a value before it is reloaded.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['is_downloadable' => true];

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
        return [
            'number' => 'integer',
            'is_downloadable' => 'boolean',
            'seo' => 'array',
            'sections' => 'array',
            'contributor_ids' => 'array',
            'status' => ContentStatusEnum::class,
            'submitted_at' => 'datetime',
            'publish_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function contentable(): MorphTo
    {
        return $this->morphTo();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by')->withTrashed();
    }

    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'submitted_by')->withTrashed();
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by')->withTrashed();
    }

    public function media(): MorphToMany
    {
        return $this->morphedByMany(Media::class, 'usable', 'content_usages');
    }

    public function pages(): MorphToMany
    {
        return $this->morphedByMany(Page::class, 'usable', 'content_usages');
    }

    public function products(): MorphToMany
    {
        return $this->morphedByMany(Product::class, 'usable', 'content_usages');
    }

    public function articles(): MorphToMany
    {
        return $this->morphedByMany(Article::class, 'usable', 'content_usages');
    }

    public function articleCategories(): MorphToMany
    {
        return $this->morphedByMany(ArticleCategory::class, 'usable', 'content_usages');
    }

    /**
     * Linked by UUID, like the files inside the sections.
     */
    public function coverImage(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'cover_image_id', 'uuid');
    }

    public function sectionTypes(): MorphToMany
    {
        return $this->morphedByMany(SectionType::class, 'usable', 'content_usages');
    }

    /**
     * Whether this person wrote any part of the version, which bars them from approving it.
     */
    public function hasContributor(Admin $admin): bool
    {
        return in_array($admin->getKey(), $this->contributor_ids, true);
    }
}
