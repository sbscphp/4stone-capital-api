<?php

namespace App\Http\Resources\Page;

use App\Http\Resources\Media\FileResource;
use App\Models\Page;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A live page in a list. Its sections come with the page itself, by slug.
 *
 * @mixin Page
 */
class PublishedPageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'slug' => $this->slug,
            'title' => $this->publishedVersion->title,
            'summary' => $this->publishedVersion->summary,
            'cover_image' => $this->publishedVersion->coverImage === null ? null : new FileResource($this->publishedVersion->coverImage),
            'is_indexable' => $this->publishedVersion->seo['is_indexable'] ?? true,
            'published_at' => $this->publishedVersion->published_at,
        ];
    }
}
