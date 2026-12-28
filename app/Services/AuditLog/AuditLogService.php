<?php

namespace App\Services\AuditLog;

use App\Enums\AuditEventEnum;
use App\Enums\UserTypeEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\ClientAccount;
use App\Models\Customer;
use App\Services\BaseService;
use App\Supports\Redactor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Context;

/**
 * Writes and lists the append-only audit trail. Call it inside the same DB transaction as the change it
 * records, so a change is never committed without its audit entry. Values are redacted first.
 *
 * The actor defaults to the authenticated admin or customer; system work (webhooks, jobs,
 * commands) records a null actor with `metadata.source` saying where it came from.
 *
 * An entry about a client account, or about a record with a `client_account_id`, is linked to that
 * account. The link is what shows it to the other holders of a joint account.
 */
class AuditLogService extends BaseService
{
    /** `actor_type` filter value for entries without an actor. */
    public const SYSTEM_ACTOR = 'system';

    /**
     * With `client_account_id`, a customer gets that account's entries plus the personal ones
     * (sign-ins, settings) of themselves and of its joint holders; staff get only the account's entries.
     *
     * @param  array{search?: string|null, event?: string|null, actor_type?: string|null, actor_id?: string|null, client_account_id?: string|null, from?: string|null, to?: string|null, sort?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, AuditLog>
     */
    public function paginate(Admin|Customer $actor, array $filters): LengthAwarePaginator
    {
        $query = AuditLog::query()
            ->visibleTo($actor)
            ->with(['actor', 'auditable', 'clientAccount'])
            ->when($filters['event'] ?? null, fn (Builder $query, string $event) => $query->where('event', $event))
            ->when($filters['actor_type'] ?? null, fn (Builder $query, string $type) => $query->where('actor_type', UserTypeEnum::tryFrom($type)?->model()))
            ->when($filters['actor_id'] ?? null, fn (Builder $query, string $uuid) => $query
                ->whereHasMorph('actor', [Admin::class, Customer::class], fn (Builder $query) => $query->withTrashed()->where('uuid', $uuid)));

        if (filled($filters['client_account_id'] ?? null)) {
            $this->filterByClientAccount($query, $actor, $filters['client_account_id']);
        }

        if (filled($filters['search'] ?? null)) {
            $columns = $actor instanceof Admin ? ['first_name', 'last_name', 'email'] : ['first_name', 'last_name'];
            $query->whereHasMorph('actor', [Admin::class, Customer::class], fn (Builder $query) => $this->applySearch($query->withTrashed(), $filters['search'], $columns));
        }

        $this->applyDateRange($query, $filters);
        $this->applySort($query, $filters, ['created_at'])->orderByDesc('id');

        return $this->paginateQuery($query, $filters);
    }

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        AuditEventEnum $event,
        ?Model $auditable = null,
        array $oldValues = [],
        array $newValues = [],
        array $metadata = [],
        Admin|Customer|null $actor = null,
    ): AuditLog {
        $actor ??= $this->currentActor();
        $request = app()->runningInConsole() ? null : request();

        return AuditLog::query()->create([
            'event' => $event,
            'actor_type' => $actor?->getMorphClass(),
            'actor_id' => $actor?->getKey(),
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'client_account_id' => $auditable instanceof ClientAccount ? $auditable->getKey() : $auditable?->getAttribute('client_account_id'),
            'old_values' => $oldValues === [] ? null : Redactor::redact($oldValues),
            'new_values' => $newValues === [] ? null : Redactor::redact($newValues),
            'metadata' => $metadata === [] ? null : Redactor::redact($metadata),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 512) : null,
            'request_id' => Context::get('request_id'),
        ]);
    }

    /**
     * @param  Builder<AuditLog>  $query
     */
    private function filterByClientAccount(Builder $query, Admin|Customer $actor, string $uuid): void
    {
        $accounts = $actor instanceof Customer ? $actor->clientAccounts() : ClientAccount::query();
        $account = $accounts->where('client_accounts.uuid', $uuid)->firstOrFail();

        $query->where(fn (Builder $query) => $query
            ->where('client_account_id', $account->getKey())
            ->when($actor instanceof Customer, fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query
                ->whereNull('client_account_id')
                ->whereIn('actor_id', $account->signInActivityMemberIds($actor)))));
    }

    private function currentActor(): Admin|Customer|null
    {
        $user = auth('sanctum')->user();

        return $user instanceof Admin || $user instanceof Customer ? $user : null;
    }
}
