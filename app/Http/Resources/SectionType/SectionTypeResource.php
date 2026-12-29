<?php

namespace App\Http\Resources\SectionType;

use App\Models\SectionType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * `fields` is all the back office needs to build the form for a section of this type.
 *
 * @mixin SectionType
 */
class SectionTypeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->uuid,
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'is_in_use' => $this->whenHas('content_versions_exists', fn (mixed $exists): bool => (bool) $exists),
            'fields' => $this->fields,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
