<?php

namespace App\Http\Resources\Role;

use App\Enums\PermissionEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * `resource` groups the permissions in the role editor.
 *
 * @property PermissionEnum $resource
 */
class PermissionResource extends JsonResource
{
    /**
     * @return array<string, string>
     */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->resource->value,
            'label' => $this->resource->label(),
            'resource' => $this->resource->resource(),
        ];
    }
}
