<?php

namespace App\Http\Controllers\v1\SiteBlock;

use App\Http\Controllers\BaseApiController;
use App\Http\Resources\SiteBlock\PublishedSiteBlockResource;
use App\Models\SiteBlock;
use App\Services\Content\SectionResolver;
use App\Services\SiteBlock\SiteBlockService;
use Illuminate\Http\JsonResponse;

/**
 * Every live block in one reply, keyed by slug, because each page of the website needs them all.
 */
class PublishedSiteBlockController extends BaseApiController
{
    public function __invoke(SiteBlockService $siteBlockService, SectionResolver $sectionResolver): JsonResponse
    {
        $blocks = $siteBlockService->published()
            ->mapWithKeys(fn (SiteBlock $siteBlock): array => [$siteBlock->slug => new PublishedSiteBlockResource($sectionResolver->resolve($siteBlock->publishedVersion))]);

        // An object even when empty, so the website always gets the same shape.
        return $this->successResponse($blocks->isEmpty() ? (object) [] : $blocks, 'Site content retrieved');
    }
}
