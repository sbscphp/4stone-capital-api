<?php

namespace App\Http\Controllers\v1\Page;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Content\ListContentVersionRequest;
use App\Http\Requests\Page\ListPageRequest;
use App\Http\Requests\Page\SavePageRequest;
use App\Http\Resources\Content\ContentVersionResource;
use App\Http\Resources\Page\PageResource;
use App\Models\Page;
use App\Services\Content\ContentVersionService;
use App\Services\Page\PageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PageController extends BaseApiController
{
    public function __construct(private readonly PageService $pageService) {}

    public function index(ListPageRequest $request): JsonResponse
    {
        return $this->paginatedResponse(PageResource::collection($this->pageService->paginate($request->validated())), 'Pages retrieved');
    }

    public function store(SavePageRequest $request): JsonResponse
    {
        $page = $this->pageService->create($request->user(), $request->validated());

        return $this->createdResponse(new PageResource($page), 'Page created');
    }

    public function show(Page $page): JsonResponse
    {
        return $this->successResponse(new PageResource($this->pageService->loadDetails($page)), 'Page retrieved');
    }

    public function update(SavePageRequest $request, Page $page): JsonResponse
    {
        $page = $this->pageService->update($request->user(), $page, $request->validated());

        return $this->successResponse(new PageResource($page), 'Page updated');
    }

    public function destroy(Request $request, Page $page): JsonResponse
    {
        $this->pageService->delete($request->user(), $page);

        return $this->successResponse(message: 'Page deleted');
    }

    public function versions(ListContentVersionRequest $request, Page $page, ContentVersionService $contentVersionService): JsonResponse
    {
        $versions = $contentVersionService->paginate($page, $request->validated());

        return $this->paginatedResponse(ContentVersionResource::collection($versions), 'Versions retrieved');
    }
}
