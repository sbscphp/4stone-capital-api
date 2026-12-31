<?php

namespace App\Http\Controllers\v1\Product;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\Product\ApproveProductRequest;
use App\Http\Resources\Product\ProductResource;
use App\Models\Product;
use App\Services\Product\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Whether customers can invest in a product: SEC approval, opening and closing.
 */
class ProductLaunchController extends BaseApiController
{
    public function __construct(private readonly ProductService $productService) {}

    public function approve(ApproveProductRequest $request, Product $product): JsonResponse
    {
        return $this->successResponse(new ProductResource($this->productService->approve($request->user(), $product, $request->validated())), 'SEC approval recorded');
    }

    public function open(Request $request, Product $product): JsonResponse
    {
        return $this->successResponse(new ProductResource($this->productService->open($request->user(), $product)), 'Product opened');
    }

    public function close(Request $request, Product $product): JsonResponse
    {
        return $this->successResponse(new ProductResource($this->productService->close($request->user(), $product)), 'Product closed');
    }
}
