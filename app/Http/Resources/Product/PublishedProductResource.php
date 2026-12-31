<?php

namespace App\Http\Resources\Product;

use App\Http\Resources\Media\FileResource;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A product as the public sees it: enough for a catalogue card. With withContent() also the SEO data
 * and sections, for its page.
 *
 * @mixin Product
 */
class PublishedProductResource extends JsonResource
{
    /** @var array<string, mixed> */
    private array $content = [];

    /**
     * Not a constructor argument: collection() passes each item's key as the second one.
     *
     * @param  array<string, mixed>  $content  From SectionResolver::resolve().
     */
    public function withContent(array $content): static
    {
        $this->content = $content;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'slug' => $this->slug,
            'name' => $this->name,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'risk_level' => $this->risk_level?->value,
            'min_investment' => $this->min_investment,
            'currency' => $this->currency,
            'status' => $this->status->value,
            'is_open_for_subscription' => $this->isOpenForSubscription(),
            'is_waitlist_open' => $this->isWaitlistOpen(),
            'title' => $this->publishedVersion->title,
            'summary' => $this->publishedVersion->summary,
            'cover_image' => $this->publishedVersion->coverImage === null ? null : new FileResource($this->publishedVersion->coverImage),
            ...$this->content,
            'published_at' => $this->publishedVersion->published_at,
        ];
    }
}
