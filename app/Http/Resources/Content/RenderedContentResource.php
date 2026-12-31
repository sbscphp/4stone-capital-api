<?php

namespace App\Http\Resources\Content;

use App\Models\ContentVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A version as the website renders it. Public: has nothing about drafts, reviews or staff.
 *
 * @mixin ContentVersion
 */
class RenderedContentResource extends JsonResource
{
    /**
     * @param  array{title: string, seo: array<string, mixed>, sections: array<int, mixed>}  $content  From SectionResolver::resolve().
     */
    public function __construct(ContentVersion $version, private readonly array $content)
    {
        parent::__construct($version);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->contentable->uuid,
            'slug' => $this->contentable->slug,
            ...$this->content,
            'published_at' => $this->published_at,
        ];
    }
}
