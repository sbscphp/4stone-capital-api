<?php

namespace App\Models;

use App\Enums\RoleEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * An admin role: one of RoleEnum (built in: cannot be renamed or deleted) or one staff created.
 * `label` is what people read; `name` is its slug and follows it when a custom role is renamed.
 */
#[Fillable(['name', 'label', 'description', 'guard_name'])]
#[Hidden(['id'])]
#[RouteKey('uuid')]
class Role extends SpatieRole
{
    use HasUuids;

    public const GUARD = 'admin';

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function isBuiltIn(): bool
    {
        return RoleEnum::tryFrom($this->name) !== null;
    }

    public function isSuperAdmin(): bool
    {
        return $this->name === RoleEnum::SUPER_ADMIN->value;
    }

    /**
     * Replaces spatie's users(), which cannot tell the guard when counting and falls back to customers.
     */
    public function admins(): MorphToMany
    {
        return $this->morphedByMany(Admin::class, 'model', config('permission.table_names.model_has_roles'), 'role_id', 'model_id');
    }
}
