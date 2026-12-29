<?php

namespace App\Http\Resources\Media;

use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * `url` is null for a private file; open it with a link from the download-link endpoint.
 *
 * @mixin Media
 */
class MediaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'purpose' => $this->purpose->value,
            'kind' => $this->kind->value,
            'title' => $this->title,
            'alt_text' => $this->alt_text,
            'url' => $this->url,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'width' => $this->width,
            'height' => $this->height,
            'uploaded_by' => $this->whenLoaded('uploader', fn () => $this->uploader?->full_name),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
