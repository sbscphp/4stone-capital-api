<?php

namespace App\Models;

use App\Models\Concerns\FlushesPublicContent;
use App\Models\Concerns\HasContentVersions;
use App\Models\Contracts\Publishable;
use Database\Factories\ArticleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One item in the research hub. `published_at` is the date readers see: when it first went live,
 * unless staff set another. Later versions do not move it.
 */
#[Fillable(['article_category_id', 'slug', 'author_name', 'tags', 'published_at'])]
#[Hidden(['id', 'published_version_id', 'article_category_id'])]
#[RouteKey('uuid')]
class Article extends Model implements Publishable
{
    /** @use HasFactory<ArticleFactory> */
    use FlushesPublicContent, HasContentVersions, HasFactory, HasUuids, SoftDeletes;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['tags' => '[]'];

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
        return ['tags' => 'array', 'published_at' => 'datetime'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ArticleCategory::class, 'article_category_id');
    }

    public function onPublish(): void
    {
        $this->published_at ??= now();
    }
}
