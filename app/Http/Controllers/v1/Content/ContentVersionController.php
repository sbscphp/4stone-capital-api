<?php

namespace App\Http\Controllers\v1\Content;

use App\Http\Controllers\BaseApiController;
use App\Http\Resources\Content\ContentVersionResource;
use App\Http\Resources\Content\RenderedContentResource;
use App\Http\Resources\Media\TemporaryLinkResource;
use App\Models\ContentVersion;
use App\Services\Content\ContentVersionService;
use App\Services\Content\SectionResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Versions of any kind of content. The steps towards publishing are in ContentPublicationController.
 */
class ContentVersionController extends BaseApiController
{
    public function __construct(private readonly ContentVersionService $contentVersionService) {}

    public function show(ContentVersion $contentVersion): JsonResponse
    {
        Gate::authorize('view', $contentVersion);
        $contentVersion->load(['media', 'createdBy', 'submittedBy', 'reviewedBy']);

        return $this->successResponse(new ContentVersionResource($contentVersion), 'Version retrieved');
    }

    public function destroy(Request $request, ContentVersion $contentVersion): JsonResponse
    {
        Gate::authorize('update', $contentVersion);
        $this->contentVersionService->discard($request->user(), $contentVersion);

        return $this->successResponse(message: 'Draft discarded');
    }

    public function restore(Request $request, ContentVersion $contentVersion): JsonResponse
    {
        Gate::authorize('update', $contentVersion);
        $draft = $this->contentVersionService->restore($request->user(), $contentVersion);

        return $this->createdResponse(new ContentVersionResource($draft), 'Version restored as a draft');
    }

    public function previewLink(ContentVersion $contentVersion): JsonResponse
    {
        Gate::authorize('view', $contentVersion);

        return $this->successResponse(new TemporaryLinkResource($this->contentVersionService->previewLink($contentVersion)), 'Preview link created');
    }

    /**
     * Public, but only through a signed preview link.
     */
    public function preview(ContentVersion $contentVersion, SectionResolver $sectionResolver): JsonResponse
    {
        abort_if($contentVersion->contentable === null, 404);

        return $this->successResponse(new RenderedContentResource($contentVersion, $sectionResolver->resolve($contentVersion)), 'Preview retrieved')
            ->header('Cache-Control', 'no-store, private');
    }
}
