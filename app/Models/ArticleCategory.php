<?php

namespace App\Models;

use Database\Factories\ArticleCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A part of the research hub. The website filters by its slug.
 */
#[Fillable(['name', 'slug', 'position'])]
#[Hidden(['id'])]
#[RouteKey('uuid')]
class ArticleCategory extends Model
{
    /** @use HasFactory<ArticleCategoryFactory> */
    use HasFactory, HasUuids;

    /**
     * Mirrors the column default, so a new category has a value before it is reloaded.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['position' => 0];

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
        return ['position' => 'integer'];
    }

    public function articles(): HasMany
    {
        return $this->hasMany(Article::class);
    }
}
