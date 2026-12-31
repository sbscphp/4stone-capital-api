<?php

namespace App\Http\Resources\Content;

use App\Http\Resources\Media\MediaResource;
use App\Models\ContentVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A version as editors work on it: `sections` hold ids, in the shape they are sent back when saving,
 * and `media` has the files those ids stand for. Lists leave the content out.
 *
 * @mixin ContentVersion
 */
class ContentVersionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'number' => $this->number,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'title' => $this->title,
            'summary' => $this->whenHas('summary'),
            'cover_image_id' => $this->whenHas('cover_image_id'),
            'document_id' => $this->whenHas('document_id'),
            'is_downloadable' => $this->whenHas('is_downloadable'),
            'seo' => $this->whenHas('seo'),
            'sections' => $this->whenHas('sections'),
            'media' => MediaResource::collection($this->whenLoaded('media')),
            'review_note' => $this->review_note,
            'created_by' => $this->whenLoaded('createdBy', fn () => $this->createdBy?->full_name),
            'submitted_by' => $this->whenLoaded('submittedBy', fn () => $this->submittedBy?->full_name),
            'reviewed_by' => $this->whenLoaded('reviewedBy', fn () => $this->reviewedBy?->full_name),
            'submitted_at' => $this->submitted_at,
            'publish_at' => $this->publish_at,
            'published_at' => $this->published_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
