<?php

namespace App\Http\Controllers\v1\WaitlistEntry;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\WaitlistEntry\CreateWaitlistEntryRequest;
use App\Http\Requests\WaitlistEntry\ListWaitlistEntryRequest;
use App\Http\Resources\WaitlistEntry\WaitlistEntryResource;
use App\Models\WaitlistEntry;
use App\Services\WaitlistEntry\WaitlistEntryService;
use App\Supports\CsvDownload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Anyone may join a waitlist; the rest is for staff.
 */
class WaitlistEntryController extends BaseApiController
{
    public function __construct(private readonly WaitlistEntryService $waitlistEntryService) {}

    public function store(CreateWaitlistEntryRequest $request): JsonResponse
    {
        if (! $request->isSpam()) {
            $this->waitlistEntryService->join($request->validated());
        }

        return $this->createdResponse(message: 'You are on the waitlist');
    }

    public function index(ListWaitlistEntryRequest $request): JsonResponse
    {
        return $this->paginatedResponse(WaitlistEntryResource::collection($this->waitlistEntryService->paginate($request->validated())), 'Waitlist retrieved');
    }

    public function export(ListWaitlistEntryRequest $request): StreamedResponse
    {
        $rows = $this->waitlistEntryService->export($request->user(), $request->validated())->map(fn (WaitlistEntry $entry): array => [
            $entry->product->name, $entry->first_name, $entry->last_name, $entry->email, $entry->phone, $entry->country, $entry->consented_at->toIso8601String(),
        ]);

        return CsvDownload::make('waitlist-'.now()->toDateString().'.csv', ['Product', 'First name', 'Last name', 'Email', 'Phone', 'Country', 'Joined at'], $rows);
    }

    public function destroy(Request $request, WaitlistEntry $waitlistEntry): JsonResponse
    {
        $this->waitlistEntryService->delete($request->user(), $waitlistEntry);

        return $this->successResponse(message: 'Waitlist entry deleted');
    }
}
