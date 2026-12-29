<?php

namespace App\Http\Controllers\v1\Media;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Media\UploadAvatarRequest;
use App\Http\Resources\Media\MediaResource;
use App\Services\Media\AvatarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in user's own profile photo, for both audiences.
 */
class AvatarController extends BaseApiController
{
    public function __construct(private readonly AvatarService $avatarService) {}

    public function store(UploadAvatarRequest $request): JsonResponse
    {
        return $this->createdResponse(new MediaResource($this->avatarService->replace($request->user(), $request->file('file'))), 'Photo updated');
    }

    public function destroy(Request $request): JsonResponse
    {
        $this->avatarService->remove($request->user());

        return $this->successResponse(message: 'Photo removed');
    }
}
