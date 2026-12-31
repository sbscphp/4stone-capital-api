<?php

namespace App\Services\WaitlistEntry;

use App\Enums\AuditEventEnum;
use App\Enums\SystemSettingEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\Product;
use App\Models\WaitlistEntry;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use App\Services\SystemSetting\SystemSettingService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\LazyCollection;

class WaitlistEntryService extends BaseService
{
    public function __construct(
        private readonly SystemSettingService $systemSettingService,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Joining twice keeps the first entry and says nothing, so nobody can find out who is on the list
     * or overwrite someone else's details.
     *
     * @param  array{product_id: string, first_name: string, last_name: string, email: string, phone?: string|null, country?: string|null}  $data
     */
    public function join(array $data): void
    {
        $product = Product::query()->where('uuid', $data['product_id'])->firstOrFail();

        if (! $product->isWaitlistOpen()) {
            throw new ApiException('This product has no waitlist at the moment.', 422);
        }

        WaitlistEntry::query()->createOrFirst(['product_id' => $product->getKey(), 'email' => $data['email']], [
            ...Arr::only($data, ['first_name', 'last_name', 'phone', 'country']),
            'consent_text' => $this->systemSettingService->value(SystemSettingEnum::FORM_CONSENT_TEXT),
            'consented_at' => now(),
        ]);
    }

    /**
     * @param  array{search?: string|null, product_id?: string|null, from?: string|null, to?: string|null, sort?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, WaitlistEntry>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        return $this->paginateQuery($this->applySort($this->filtered($filters), $filters, ['created_at', 'last_name', 'email'])->orderByDesc('id'), $filters);
    }

    /**
     * Audited, because personal details leave the platform.
     *
     * @param  array{search?: string|null, product_id?: string|null, from?: string|null, to?: string|null}  $filters
     * @return LazyCollection<int, WaitlistEntry>
     */
    public function export(Admin $actor, array $filters): LazyCollection
    {
        $query = $this->filtered($filters);
        $this->auditLogService->record(AuditEventEnum::WAITLIST_EXPORTED, metadata: ['count' => $query->count(), 'filters' => array_filter($filters)], actor: $actor);

        return $query->lazyById(500);
    }

    /**
     * For people who ask to be forgotten, so the audit entry does not name them.
     */
    public function delete(Admin $actor, WaitlistEntry $entry): void
    {
        $this->transaction(function () use ($actor, $entry): void {
            $this->auditLogService->record(AuditEventEnum::WAITLIST_ENTRY_DELETED, $entry, ['product' => $entry->product->name], actor: $actor);
            $entry->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<WaitlistEntry>
     */
    private function filtered(array $filters): Builder
    {
        $query = WaitlistEntry::query()
            ->with('product')
            ->when($filters['product_id'] ?? null, fn (Builder $query, string $uuid) => $query->whereHas('product', fn (Builder $query) => $query->where('uuid', $uuid)));

        $this->applySearch($query, $filters['search'] ?? null, ['first_name', 'last_name', 'email', 'phone']);

        return $this->applyDateRange($query, $filters);
    }
}
