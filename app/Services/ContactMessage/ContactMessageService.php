<?php

namespace App\Services\ContactMessage;

use App\Enums\AuditEventEnum;
use App\Enums\PermissionEnum;
use App\Enums\SystemSettingEnum;
use App\Models\Admin;
use App\Models\ContactMessage;
use App\Notifications\ContactMessage\ContactMessageReceivedNotification;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use App\Services\SystemSetting\SystemSettingService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\LazyCollection;

class ContactMessageService extends BaseService
{
    public function __construct(
        private readonly SystemSettingService $systemSettingService,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Keeps the message and tells the staff who answer them. The visitor gets no email: anyone could
     * use the form to send mail to someone else's address.
     *
     * @param  array{name: string, email: string, phone?: string|null, subject?: string|null, message: string}  $data
     */
    public function receive(array $data): void
    {
        $message = ContactMessage::query()->create([
            ...Arr::only($data, ['name', 'email', 'phone', 'subject', 'message']),
            'consent_text' => $this->systemSettingService->value(SystemSettingEnum::FORM_CONSENT_TEXT),
            'consented_at' => now(),
        ]);

        Notification::send(
            Admin::query()->activeWithPermission(PermissionEnum::CONTACT_MESSAGES_MANAGE)->get(),
            new ContactMessageReceivedNotification($message->uuid),
        );
    }

    /**
     * @param  array{search?: string|null, is_handled?: string|null, from?: string|null, to?: string|null, sort?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, ContactMessage>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->paginateQuery($this->applySort($this->filtered($filters), $filters, ['created_at', 'handled_at', 'name'])->orderByDesc('id'), $filters);
    }

    public function setHandled(Admin $actor, ContactMessage $message, bool $isHandled): ContactMessage
    {
        return $this->transaction(function () use ($actor, $message, $isHandled): ContactMessage {
            $message = ContactMessage::query()->lockForUpdate()->findOrFail($message->getKey());
            $wasHandled = $message->handled_at !== null;

            if ($wasHandled !== $isHandled) {
                $message->update(['handled_at' => $isHandled ? now() : null, 'handled_by' => $isHandled ? $actor->getKey() : null]);
                $this->auditLogService->record(AuditEventEnum::CONTACT_MESSAGE_UPDATED, $message, ['is_handled' => $wasHandled], ['is_handled' => $isHandled], actor: $actor);
            }

            return $message->load('handledBy');
        });
    }

    /**
     * Audited, because personal details leave the platform.
     *
     * @param  array{search?: string|null, is_handled?: string|null, from?: string|null, to?: string|null}  $filters
     * @return LazyCollection<int, ContactMessage>
     */
    public function export(Admin $actor, array $filters): LazyCollection
    {
        $query = $this->filtered($filters);
        $this->auditLogService->record(AuditEventEnum::CONTACT_MESSAGES_EXPORTED, metadata: ['count' => $query->count(), 'filters' => array_filter($filters)], actor: $actor);

        return $query->lazyById(500);
    }

    /**
     * For people who ask to be forgotten, so the audit entry does not name them.
     */
    public function delete(Admin $actor, ContactMessage $message): void
    {
        $this->transaction(function () use ($actor, $message): void {
            $this->auditLogService->record(AuditEventEnum::CONTACT_MESSAGE_DELETED, $message, actor: $actor);
            $message->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<ContactMessage>
     */
    private function filtered(array $filters): Builder
    {
        $query = ContactMessage::query()
            ->with('handledBy')
            ->when(isset($filters['is_handled']), fn (Builder $query) => $query->whereNull('handled_at', not: filter_var($filters['is_handled'], FILTER_VALIDATE_BOOLEAN)));

        $this->applySearch($query, $filters['search'] ?? null, ['name', 'email', 'subject', 'message']);

        return $this->applyDateRange($query, $filters);
    }
}
