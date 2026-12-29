<?php

namespace App\Http\Controllers\v1\Article;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Article\ListArticleRequest;
use App\Http\Requests\Article\SaveArticleRequest;
use App\Http\Requests\Content\ListContentVersionRequest;
use App\Http\Resources\Article\ArticleResource;
use App\Http\Resources\Content\ContentVersionResource;
use App\Models\Article;
use App\Services\Article\ArticleService;
use App\Services\Content\ContentVersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ArticleController extends BaseApiController
{
    public function __construct(private readonly ArticleService $articleService) {}

    public function index(ListArticleRequest $request): JsonResponse
    {
        return $this->paginatedResponse(ArticleResource::collection($this->articleService->paginate($request->validated())), 'Articles retrieved');
    }

    public function store(SaveArticleRequest $request): JsonResponse
    {
        $article = $this->articleService->create($request->user(), $request->validated());

        return $this->createdResponse(new ArticleResource($article), 'Article created');
    }

    public function show(Article $article): JsonResponse
    {
        return $this->successResponse(new ArticleResource($this->articleService->loadDetails($article)), 'Article retrieved');
    }

    public function update(SaveArticleRequest $request, Article $article): JsonResponse
    {
        $article = $this->articleService->update($request->user(), $article, $request->validated());

        return $this->successResponse(new ArticleResource($article), 'Article updated');
    }

    public function destroy(Request $request, Article $article): JsonResponse
    {
        $this->articleService->delete($request->user(), $article);

        return $this->successResponse(message: 'Article deleted');
    }

    public function versions(ListContentVersionRequest $request, Article $article, ContentVersionService $contentVersionService): JsonResponse
    {
        $versions = $contentVersionService->paginate($article, $request->validated());

        return $this->paginatedResponse(ContentVersionResource::collection($versions), 'Versions retrieved');
    }
}
