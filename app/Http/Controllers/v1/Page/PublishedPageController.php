<?php

namespace App\Http\Controllers\v1\Page;

use App\Http\Controllers\BaseApiController;
use App\Http\Resources\Content\RenderedContentResource;
use App\Services\Content\SectionResolver;
use App\Services\Page\PageService;
use Illuminate\Http\JsonResponse;

/**
 * A live page, for the website. Apart from PageController because it is found by slug and never
 * shows anything that is not published.
 */
class PublishedPageController extends BaseApiController
{
    public function __invoke(string $slug, PageService $pageService, SectionResolver $sectionResolver): JsonResponse
    {
        $page = $pageService->findPublished($slug);
        $version = $page->publishedVersion->setRelation('contentable', $page);

        return $this->successResponse(new RenderedContentResource($version, $sectionResolver->resolve($version)), 'Page retrieved');
    }
}
