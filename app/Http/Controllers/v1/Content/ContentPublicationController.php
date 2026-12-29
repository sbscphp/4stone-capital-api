<?php

namespace App\Http\Controllers\v1\Content;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Content\PublishContentRequest;
use App\Http\Requests\Content\RequestChangesRequest;
use App\Http\Resources\Content\ContentVersionResource;
use App\Models\ContentVersion;
use App\Services\Content\ContentVersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Moves a version through review and onto the website.
 */
class ContentPublicationController extends BaseApiController
{
    public function __construct(private readonly ContentVersionService $contentVersionService) {}

    public function submit(Request $request, ContentVersion $contentVersion): JsonResponse
    {
        Gate::authorize('update', $contentVersion);

        return $this->versionResponse($this->contentVersionService->submit($request->user(), $contentVersion), 'Submitted for review');
    }

    public function withdraw(Request $request, ContentVersion $contentVersion): JsonResponse
    {
        Gate::authorize('update', $contentVersion);

        return $this->versionResponse($this->contentVersionService->withdraw($request->user(), $contentVersion), 'Returned to draft');
    }

    public function requestChanges(RequestChangesRequest $request, ContentVersion $contentVersion): JsonResponse
    {
        Gate::authorize('publish', $contentVersion);

        return $this->versionResponse($this->contentVersionService->requestChanges($request->user(), $contentVersion, $request->validated('note')), 'Changes requested');
    }

    public function publish(PublishContentRequest $request, ContentVersion $contentVersion): JsonResponse
    {
        Gate::authorize('publish', $contentVersion);
        $publishAt = $request->publishAt();
        $version = $this->contentVersionService->publish($request->user(), $contentVersion, $publishAt);

        return $this->versionResponse($version, $publishAt === null ? 'Published' : 'Scheduled');
    }

    public function unpublish(Request $request, ContentVersion $contentVersion): JsonResponse
    {
        Gate::authorize('publish', $contentVersion);

        return $this->versionResponse($this->contentVersionService->unpublish($request->user(), $contentVersion), 'Unpublished');
    }

    private function versionResponse(ContentVersion $version, string $message): JsonResponse
    {
        return $this->successResponse(new ContentVersionResource($version->load(['createdBy', 'submittedBy', 'reviewedBy'])), $message);
    }
}
