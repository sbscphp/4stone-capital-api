<?php

namespace App\Http\Resources\Media;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Wraps `['url' => …, 'expires_at' => …]`. `expires_at` is null when the link does not expire.
 */
class TemporaryLinkResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['url' => $this->resource['url'], 'expires_at' => $this->resource['expires_at']];
    }
}
