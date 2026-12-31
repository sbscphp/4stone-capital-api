<?php

namespace App\Http\Controllers\v1\Media;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Media\ListMediaRequest;
use App\Http\Requests\Media\UpdateMediaRequest;
use App\Http\Requests\Media\UploadMediaRequest;
use App\Http\Resources\Media\MediaResource;
use App\Http\Resources\Media\TemporaryLinkResource;
use App\Models\Media;
use App\Services\Media\MediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Files for any use: website content, photos, onboarding documents and so on. Whoever uploads one
 * passes its id to the endpoint that uses it, e.g. `cover_image_id` or `avatar_id`.
 */
class MediaController extends BaseApiController
{
    public function __construct(private readonly MediaService $mediaService) {}

    public function index(ListMediaRequest $request): JsonResponse
    {
        return $this->paginatedResponse(MediaResource::collection($this->mediaService->paginate($request->user(), $request->validated())), 'Files retrieved');
    }

    public function store(UploadMediaRequest $request): JsonResponse
    {
        $media = $this->mediaService->upload($request->user(), $request->file('file'), $request->safe()->except('file'));

        return $this->createdResponse(new MediaResource($media), 'File uploaded');
    }

    public function show(Media $media): JsonResponse
    {
        Gate::authorize('view', $media);

        return $this->successResponse(new MediaResource($media->load('uploader')), 'File retrieved');
    }

    public function update(UpdateMediaRequest $request, Media $media): JsonResponse
    {
        Gate::authorize('update', $media);
        $media = $this->mediaService->update($request->user(), $media, $request->validated());

        return $this->successResponse(new MediaResource($media), 'File updated');
    }

    public function destroy(Request $request, Media $media): JsonResponse
    {
        Gate::authorize('delete', $media);
        $this->mediaService->delete($request->user(), $media);

        return $this->successResponse(message: 'File deleted');
    }

    public function downloadLink(Request $request, Media $media): JsonResponse
    {
        Gate::authorize('view', $media);

        return $this->successResponse(new TemporaryLinkResource($this->mediaService->downloadLink($request->user(), $media)), 'Link created');
    }
}
