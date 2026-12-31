<?php

namespace App\Http\Controllers\v1\ContactMessage;

use App\Http\Controllers\BaseApiController;
use App\Http\Requests\ContactMessage\CreateContactMessageRequest;
use App\Http\Requests\ContactMessage\ListContactMessageRequest;
use App\Http\Requests\ContactMessage\UpdateContactMessageRequest;
use App\Http\Resources\ContactMessage\ContactMessageResource;
use App\Models\ContactMessage;
use App\Services\ContactMessage\ContactMessageService;
use App\Supports\CsvDownload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Anyone may send a message; the rest is for staff.
 */
class ContactMessageController extends BaseApiController
{
    public function __construct(private readonly ContactMessageService $contactMessageService) {}

    public function store(CreateContactMessageRequest $request): JsonResponse
    {
        if (! $request->isSpam()) {
            $this->contactMessageService->receive($request->validated());
        }

        return $this->createdResponse(message: 'Message sent');
    }

    public function index(ListContactMessageRequest $request): JsonResponse
    {
        return $this->paginatedResponse(ContactMessageResource::collection($this->contactMessageService->paginate($request->validated())), 'Messages retrieved');
    }

    public function show(ContactMessage $contactMessage): JsonResponse
    {
        return $this->successResponse(new ContactMessageResource($contactMessage->load('handledBy')), 'Message retrieved');
    }

    public function update(UpdateContactMessageRequest $request, ContactMessage $contactMessage): JsonResponse
    {
        $message = $this->contactMessageService->setHandled($request->user(), $contactMessage, $request->boolean('is_handled'));

        return $this->successResponse(new ContactMessageResource($message), 'Message updated');
    }

    public function export(ListContactMessageRequest $request): StreamedResponse
    {
        $rows = $this->contactMessageService->export($request->user(), $request->validated())->map(fn (ContactMessage $message): array => [
            $message->name, $message->email, $message->phone, $message->subject, $message->message, $message->created_at->toIso8601String(), $message->handled_at?->toIso8601String(), $message->handledBy?->full_name,
        ]);

        return CsvDownload::make('contact-messages-'.now()->toDateString().'.csv', ['Name', 'Email', 'Phone', 'Subject', 'Message', 'Sent at', 'Handled at', 'Handled by'], $rows);
    }

    public function destroy(Request $request, ContactMessage $contactMessage): JsonResponse
    {
        $this->contactMessageService->delete($request->user(), $contactMessage);

        return $this->successResponse(message: 'Message deleted');
    }
}
