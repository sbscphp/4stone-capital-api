<?php

namespace App\Http\Controllers\v1\Article;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Article\ListPublishedArticleRequest;
use App\Http\Resources\Article\PublishedArticleResource;
use App\Services\Article\ArticleService;
use App\Services\Content\SectionResolver;
use Illuminate\Http\JsonResponse;

/**
 * The research hub on the website: live articles only, found by slug.
 */
class PublishedArticleController extends BaseApiController
{
    public function __construct(private readonly ArticleService $articleService) {}

    public function index(ListPublishedArticleRequest $request): JsonResponse
    {
        return $this->paginatedResponse(PublishedArticleResource::collection($this->articleService->paginatePublished($request->validated())), 'Articles retrieved');
    }

    public function show(string $slug, SectionResolver $sectionResolver): JsonResponse
    {
        $article = $this->articleService->findPublished($slug);
        $content = $sectionResolver->resolve($article->publishedVersion);

        return $this->successResponse((new PublishedArticleResource($article))->withContent($content), 'Article retrieved');
    }
}
