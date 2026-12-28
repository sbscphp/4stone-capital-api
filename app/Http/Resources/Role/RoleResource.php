<?php

namespace App\Http\Resources\Role;

use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Use `id` in URLs, and `name` as `role` when inviting or filtering staff. `name` changes when a role is renamed; `id` never does.
 *
 * @mixin Role
 */
class RoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'id' => $this->uuid,
            'name' => $this->name,
            'label' => $this->label,
            'description' => $this->description,
            'is_built_in' => $this->isBuiltIn(),
            'permissions' => $this->whenLoaded('permissions', fn () => $this->permissions->pluck('name')),
            'admins_count' => $this->whenCounted('admins'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
