<?php

namespace App\Http\Controllers\v1\Admin;

use App\Enums\AccountStatusEnum;
use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Admin\CreateAdminRequest;
use App\Http\Requests\Admin\ListAdminRequest;
use App\Http\Requests\Admin\UpdateAdminRequest;
use App\Http\Resources\Admin\AdminResource;
use App\Models\Admin;
use App\Services\Admin\AdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Back-office staff accounts.
 */
class AdminController extends BaseApiController
{
    public function __construct(private readonly AdminService $adminService) {}

    public function index(ListAdminRequest $request): JsonResponse
    {
        return $this->paginatedResponse(
            AdminResource::collection($this->adminService->paginate($request->validated())),
            'Staff retrieved'
        );
    }

    public function store(CreateAdminRequest $request): JsonResponse
    {
        $admin = $this->adminService->create($request->user(), $request->validated());

        return $this->createdResponse(new AdminResource($admin)->withSettings(false), 'Invitation sent');
    }

    public function show(Admin $admin): JsonResponse
    {
        return $this->successResponse(new AdminResource($admin->load(['roles', 'invitedBy', 'avatar']))->withSettings(false), 'Staff member retrieved');
    }

    public function update(UpdateAdminRequest $request, Admin $admin): JsonResponse
    {
        $admin = $this->adminService->update($request->user(), $admin, $request->validated());

        return $this->successResponse(new AdminResource($admin)->withSettings(false), 'Staff member updated');
    }

    public function toggleStatus(Request $request, Admin $admin): JsonResponse
    {
        Gate::authorize('update', $admin);

        $admin = $this->adminService->toggleStatus($request->user(), $admin);

        return $this->successResponse(
            new AdminResource($admin)->withSettings(false),
            $admin->status === AccountStatusEnum::ACTIVE ? 'Staff member activated' : 'Staff member deactivated',
        );
    }
}
