<?php

namespace App\Http\Resources\SiteBlock;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One live block. Wraps the array from SectionResolver::resolve().
 */
class PublishedSiteBlockResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['title' => $this->resource['title'], 'sections' => $this->resource['sections']];
    }
}
