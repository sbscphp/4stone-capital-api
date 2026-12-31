<?php

namespace App\Http\Resources\Article;

use App\Http\Resources\ArticleCategory\ArticleCategoryResource;
use App\Http\Resources\Content\ContentVersionResource;
use App\Models\Article;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An article in the back office. `status` is that of the newest version; `is_live` says whether the
 * public sees the article, which may be an older version.
 *
 * @mixin Article
 */
class ArticleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'slug' => $this->slug,
            'title' => $this->whenLoaded('latestVersion', fn () => $this->latestVersion?->title),
            'category' => new ArticleCategoryResource($this->whenLoaded('category')),
            'tags' => $this->tags,
            'author_name' => $this->author_name,
            'status' => $this->whenLoaded('latestVersion', fn () => $this->latestVersion?->status->value),
            'is_live' => $this->isLive(),
            'published_at' => $this->published_at,
            'working_version' => new ContentVersionResource($this->whenLoaded('workingVersion')),
            'published_version' => new ContentVersionResource($this->whenLoaded('publishedVersion')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
