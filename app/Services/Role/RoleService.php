<?php

namespace App\Services\Role;

use App\Enums\AuditEventEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\Role;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * Admin roles and the permissions they carry. Nobody can hand out a permission they lack, so
 * managing roles is never a way to gain access.
 */
class RoleService extends BaseService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    /**
     * Oldest first unless sorted, which puts the built-in roles at the top.
     *
     * @param  array{search?: string|null, from?: string|null, to?: string|null, sort?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, Role>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = Role::query()->with('permissions')->withCount('admins');

        $this->applySearch($query, $filters['search'] ?? null, ['label', 'name', 'description']);
        $this->applyDateRange($query, $filters);
        $this->applySort($query, $filters, ['label', 'created_at'], 'id')->orderBy('id');

        return $this->paginateQuery($query, $filters);
    }

    /**
     * @param  array{label: string, description?: string|null, permissions: array<int, string>}  $data
     */
    public function create(Admin $actor, array $data): Role
    {
        $this->ensureHolds($actor, $data['permissions']);

        return $this->transaction(function () use ($actor, $data): Role {
            $role = Role::query()->create([
                'name' => self::nameFor($data['label']),
                'label' => $data['label'],
                'description' => $data['description'] ?? null,
                'guard_name' => Role::GUARD,
            ]);
            $role->syncPermissions($data['permissions']);
            $this->auditLogService->record(AuditEventEnum::ROLE_CREATED, $role, newValues: $this->snapshot($role), actor: $actor);

            return $this->loadDetails($role);
        });
    }

    /**
     * Renaming a custom role changes its `name` with its `label`. Code finds built-in roles by name,
     * so those keep both.
     *
     * @param  array{label?: string, description?: string|null, permissions?: array<int, string>}  $data
     */
    public function update(Admin $actor, Role $role, array $data): Role
    {
        if ($role->isSuperAdmin()) {
            throw new ApiException('The super admin role cannot be changed.', 422);
        }

        if ($role->isBuiltIn() && isset($data['label']) && $data['label'] !== $role->label) {
            throw new ApiException('Built-in roles cannot be renamed.', 422);
        }

        $this->ensureHolds($actor, $data['permissions'] ?? []);

        return $this->transaction(function () use ($actor, $role, $data): Role {
            $old = $this->snapshot($role);

            $role->fill(collect($data)->only(['label', 'description'])->all());

            if (isset($data['label']) && ! $role->isBuiltIn()) {
                $role->name = self::nameFor($data['label']);
            }

            $role->save();

            if (isset($data['permissions'])) {
                $role->syncPermissions($data['permissions']);
            }

            $new = $this->snapshot($role);

            if ($old !== $new) {
                $this->auditLogService->record(AuditEventEnum::ROLE_UPDATED, $role, $old, $new, actor: $actor);
            }

            return $this->loadDetails($role);
        });
    }

    public function delete(Admin $actor, Role $role): void
    {
        if ($role->isBuiltIn()) {
            throw new ApiException('Built-in roles cannot be deleted.', 422);
        }

        $this->transaction(function () use ($actor, $role): void {
            if ($role->admins()->withTrashed()->exists()) {
                throw new ApiException('This role is assigned to staff. Give them another role first.', 422);
            }

            $this->auditLogService->record(AuditEventEnum::ROLE_DELETED, $role, $this->snapshot($role), actor: $actor);
            $role->delete();
        });
    }

    /**
     * `name` is always the slug of `label`.
     */
    public static function nameFor(string $label): string
    {
        return Str::slug($label, '_');
    }

    public function loadDetails(Role $role): Role
    {
        return $role->load('permissions')->loadCount('admins');
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function ensureHolds(Admin $actor, array $permissions): void
    {
        foreach ($permissions as $permission) {
            if ($actor->cannot($permission)) {
                throw new ApiException('You cannot grant a permission you do not have.', 403);
            }
        }
    }

    /**
     * @return array{name: string, label: string|null, description: string|null, permissions: array<int, string>}
     */
    private function snapshot(Role $role): array
    {
        return [
            'name' => $role->name,
            'label' => $role->label,
            'description' => $role->description,
            'permissions' => $role->permissions()->orderBy('name')->pluck('name')->all(),
        ];
    }
}
