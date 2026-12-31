<?php

namespace App\Http\Controllers\v1\Product;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Content\ListContentVersionRequest;
use App\Http\Requests\Product\ListProductRequest;
use App\Http\Requests\Product\SaveProductRequest;
use App\Http\Resources\Content\ContentVersionResource;
use App\Http\Resources\Product\ProductResource;
use App\Models\Product;
use App\Services\Content\ContentVersionService;
use App\Services\Product\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends BaseApiController
{
    public function __construct(private readonly ProductService $productService) {}

    public function index(ListProductRequest $request): JsonResponse
    {
        return $this->paginatedResponse(ProductResource::collection($this->productService->paginate($request->validated())), 'Products retrieved');
    }

    public function store(SaveProductRequest $request): JsonResponse
    {
        $product = $this->productService->create($request->user(), $request->validated());

        return $this->createdResponse(new ProductResource($product), 'Product created');
    }

    public function show(Product $product): JsonResponse
    {
        return $this->successResponse(new ProductResource($this->productService->loadDetails($product)), 'Product retrieved');
    }

    public function update(SaveProductRequest $request, Product $product): JsonResponse
    {
        $product = $this->productService->update($request->user(), $product, $request->validated());

        return $this->successResponse(new ProductResource($product), 'Product updated');
    }

    public function destroy(Request $request, Product $product): JsonResponse
    {
        $this->productService->delete($request->user(), $product);

        return $this->successResponse(message: 'Product deleted');
    }

    public function versions(ListContentVersionRequest $request, Product $product, ContentVersionService $contentVersionService): JsonResponse
    {
        $versions = $contentVersionService->paginate($product, $request->validated());

        return $this->paginatedResponse(ContentVersionResource::collection($versions), 'Versions retrieved');
    }
}
