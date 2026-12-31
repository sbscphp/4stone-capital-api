<?php

namespace App\Http\Controllers\v1\SectionType;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\SectionType\CreateSectionTypeRequest;
use App\Http\Requests\SectionType\ListSectionTypeRequest;
use App\Http\Requests\SectionType\UpdateSectionTypeRequest;
use App\Http\Resources\SectionType\SectionTypeResource;
use App\Models\SectionType;
use App\Services\SectionType\SectionTypeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SectionTypeController extends BaseApiController
{
    public function __construct(private readonly SectionTypeService $sectionTypeService) {}

    public function index(ListSectionTypeRequest $request): JsonResponse
    {
        return $this->paginatedResponse(SectionTypeResource::collection($this->sectionTypeService->paginate($request->validated())), 'Section types retrieved');
    }

    public function store(CreateSectionTypeRequest $request): JsonResponse
    {
        $sectionType = $this->sectionTypeService->create($request->user(), $request->validated());

        return $this->createdResponse(new SectionTypeResource($sectionType), 'Section type created');
    }

    public function show(SectionType $sectionType): JsonResponse
    {
        return $this->successResponse(new SectionTypeResource($this->sectionTypeService->loadDetails($sectionType)), 'Section type retrieved');
    }

    public function update(UpdateSectionTypeRequest $request, SectionType $sectionType): JsonResponse
    {
        $sectionType = $this->sectionTypeService->update($request->user(), $sectionType, $request->safe()->except('key'));

        return $this->successResponse(new SectionTypeResource($sectionType), 'Section type updated');
    }

    public function destroy(Request $request, SectionType $sectionType): JsonResponse
    {
        $this->sectionTypeService->delete($request->user(), $sectionType);

        return $this->successResponse(message: 'Section type deleted');
    }
}
