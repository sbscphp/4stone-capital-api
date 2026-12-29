<?php

namespace App\Http\Resources\Product;

use App\Http\Resources\Content\ContentVersionResource;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A product in the back office. `status` is about investing, `content_status` about the newest
 * version of its page, and `is_live` says whether the website shows it.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'slug' => $this->slug,
            'name' => $this->name,
            'erp_code' => $this->erp_code,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'risk_level' => $this->risk_level?->value,
            'min_investment' => $this->min_investment,
            'currency' => $this->currency,
            'sec_approval_reference' => $this->sec_approval_reference,
            'sec_approved_at' => $this->sec_approved_at?->toDateString(),
            'status' => $this->status->value,
            'position' => $this->position,
            'content_status' => $this->whenLoaded('latestVersion', fn () => $this->latestVersion?->status->value),
            'is_live' => $this->isLive(),
            'working_version' => new ContentVersionResource($this->whenLoaded('workingVersion')),
            'published_version' => new ContentVersionResource($this->whenLoaded('publishedVersion')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
