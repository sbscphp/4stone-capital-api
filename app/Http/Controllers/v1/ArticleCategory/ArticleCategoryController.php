<?php

namespace App\Http\Controllers\v1\ArticleCategory;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\ArticleCategory\SaveArticleCategoryRequest;
use App\Http\Resources\ArticleCategory\ArticleCategoryResource;
use App\Models\ArticleCategory;
use App\Services\ArticleCategory\ArticleCategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ArticleCategoryController extends BaseApiController
{
    public function __construct(private readonly ArticleCategoryService $articleCategoryService) {}

    public function index(): JsonResponse
    {
        return $this->successResponse(ArticleCategoryResource::collection($this->articleCategoryService->all()), 'Categories retrieved');
    }

    /**
     * For the website: the same list, counting live articles only.
     */
    public function published(): JsonResponse
    {
        return $this->successResponse(ArticleCategoryResource::collection($this->articleCategoryService->all(countsLiveOnly: true)), 'Categories retrieved');
    }

    public function store(SaveArticleCategoryRequest $request): JsonResponse
    {
        $category = $this->articleCategoryService->create($request->user(), $request->validated());

        return $this->createdResponse(new ArticleCategoryResource($category), 'Category created');
    }

    public function update(SaveArticleCategoryRequest $request, ArticleCategory $articleCategory): JsonResponse
    {
        $category = $this->articleCategoryService->update($request->user(), $articleCategory, $request->validated());

        return $this->successResponse(new ArticleCategoryResource($category), 'Category updated');
    }

    public function destroy(Request $request, ArticleCategory $articleCategory): JsonResponse
    {
        $this->articleCategoryService->delete($request->user(), $articleCategory);

        return $this->successResponse(message: 'Category deleted');
    }
}
