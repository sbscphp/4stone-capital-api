<?php

namespace App\Http\Resources\Page;

use App\Http\Resources\Content\ContentVersionResource;
use App\Models\Page;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A page in the back office. `status` is that of the newest version; `is_live` says whether the
 * public sees the page, which may be an older version.
 *
 * @mixin Page
 */
class PageResource extends JsonResource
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
            'status' => $this->whenLoaded('latestVersion', fn () => $this->latestVersion?->status->value),
            'is_live' => $this->isLive(),
            'working_version' => new ContentVersionResource($this->whenLoaded('workingVersion')),
            'published_version' => new ContentVersionResource($this->whenLoaded('publishedVersion')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
