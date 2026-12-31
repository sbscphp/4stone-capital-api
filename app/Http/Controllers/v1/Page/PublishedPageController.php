<?php

namespace App\Http\Controllers\v1\Page;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Page\ListPublishedPageRequest;
use App\Http\Resources\Content\RenderedContentResource;
use App\Http\Resources\Page\PublishedPageResource;
use App\Services\Content\SectionResolver;
use App\Services\Page\PageService;
use Illuminate\Http\JsonResponse;

/**
 * Live pages, for the website. Apart from PageController because they are found by slug and it never
 * shows anything that is not published.
 */
class PublishedPageController extends BaseApiController
{
    public function __construct(private readonly PageService $pageService) {}

    public function index(ListPublishedPageRequest $request): JsonResponse
    {
        return $this->paginatedResponse(PublishedPageResource::collection($this->pageService->paginatePublished($request->validated())), 'Pages retrieved');
    }

    public function show(string $slug, SectionResolver $sectionResolver): JsonResponse
    {
        $page = $this->pageService->findPublished($slug);
        $version = $page->publishedVersion->setRelation('contentable', $page);

        return $this->successResponse(new RenderedContentResource($version, $sectionResolver->resolve($version)), 'Page retrieved');
    }
}
