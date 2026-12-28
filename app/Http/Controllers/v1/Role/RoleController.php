<?php

namespace App\Http\Controllers\v1\Role;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Role\CreateRoleRequest;
use App\Http\Requests\Role\ListRoleRequest;
use App\Http\Requests\Role\UpdateRoleRequest;
use App\Http\Resources\Role\RoleResource;
use App\Models\Role;
use App\Services\Role\RoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class RoleController extends BaseApiController
{
    public function __construct(private readonly RoleService $roleService) {}

    public function index(ListRoleRequest $request): JsonResponse
    {
        return $this->paginatedResponse(RoleResource::collection($this->roleService->paginate($request->validated())), 'Roles retrieved');
    }

    public function store(CreateRoleRequest $request): JsonResponse
    {
        $role = $this->roleService->create($request->user(), $request->validated());

        return $this->createdResponse(new RoleResource($role), 'Role created');
    }

    public function show(Role $role): JsonResponse
    {
        return $this->successResponse(new RoleResource($this->roleService->loadDetails($role)), 'Role retrieved');
    }

    public function update(UpdateRoleRequest $request, Role $role): JsonResponse
    {
        $role = $this->roleService->update($request->user(), $role, $request->validated());

        return $this->successResponse(new RoleResource($role), 'Role updated');
    }

    public function destroy(Request $request, Role $role): JsonResponse
    {
        Gate::authorize('delete', $role);
        $this->roleService->delete($request->user(), $role);

        return $this->successResponse(message: 'Role deleted');
    }
}
