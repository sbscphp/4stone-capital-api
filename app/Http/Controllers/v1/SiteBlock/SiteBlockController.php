<?php

namespace App\Http\Controllers\v1\SiteBlock;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Content\ListContentVersionRequest;
use App\Http\Requests\SiteBlock\ListSiteBlockRequest;
use App\Http\Requests\SiteBlock\SaveSiteBlockRequest;
use App\Http\Resources\Content\ContentVersionResource;
use App\Http\Resources\SiteBlock\SiteBlockResource;
use App\Models\SiteBlock;
use App\Services\Content\ContentVersionService;
use App\Services\SiteBlock\SiteBlockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SiteBlockController extends BaseApiController
{
    public function __construct(private readonly SiteBlockService $siteBlockService) {}

    public function index(ListSiteBlockRequest $request): JsonResponse
    {
        return $this->paginatedResponse(SiteBlockResource::collection($this->siteBlockService->paginate($request->validated())), 'Site blocks retrieved');
    }

    public function store(SaveSiteBlockRequest $request): JsonResponse
    {
        $siteBlock = $this->siteBlockService->create($request->user(), $request->validated());

        return $this->createdResponse(new SiteBlockResource($siteBlock), 'Site block created');
    }

    public function show(SiteBlock $siteBlock): JsonResponse
    {
        return $this->successResponse(new SiteBlockResource($this->siteBlockService->loadDetails($siteBlock)), 'Site block retrieved');
    }

    public function update(SaveSiteBlockRequest $request, SiteBlock $siteBlock): JsonResponse
    {
        $siteBlock = $this->siteBlockService->update($request->user(), $siteBlock, $request->validated());

        return $this->successResponse(new SiteBlockResource($siteBlock), 'Site block updated');
    }

    public function destroy(Request $request, SiteBlock $siteBlock): JsonResponse
    {
        $this->siteBlockService->delete($request->user(), $siteBlock);

        return $this->successResponse(message: 'Site block deleted');
    }

    public function versions(ListContentVersionRequest $request, SiteBlock $siteBlock, ContentVersionService $contentVersionService): JsonResponse
    {
        $versions = $contentVersionService->paginate($siteBlock, $request->validated());

        return $this->paginatedResponse(ContentVersionResource::collection($versions), 'Versions retrieved');
    }
}
