<?php

namespace App\Http\Controllers\v1\Product;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Product\ListPublishedProductRequest;
use App\Http\Resources\Product\PublishedProductResource;
use App\Services\Content\SectionResolver;
use App\Services\Product\ProductService;
use Illuminate\Http\JsonResponse;

/**
 * The catalogue on the website: live products only, found by slug.
 */
class PublishedProductController extends BaseApiController
{
    public function __construct(private readonly ProductService $productService) {}

    public function index(ListPublishedProductRequest $request): JsonResponse
    {
        return $this->paginatedResponse(PublishedProductResource::collection($this->productService->paginatePublished($request->validated())), 'Products retrieved');
    }

    public function show(string $slug, SectionResolver $sectionResolver): JsonResponse
    {
        $product = $this->productService->findPublished($slug);
        $content = $sectionResolver->resolve($product->publishedVersion);

        return $this->successResponse((new PublishedProductResource($product))->withContent($content), 'Product retrieved');
    }
}
