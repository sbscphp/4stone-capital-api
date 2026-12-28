<?php

namespace App\Models;

use App\Enums\AuditEventEnum;
use App\Enums\ClientAccountTypeEnum;
use App\Enums\PermissionEnum;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * One immutable audit entry. Written only through AuditLogService; any attempt to change or
 * delete a saved entry throws.
 */
#[Fillable(['event', 'actor_type', 'actor_id', 'auditable_type', 'auditable_id', 'client_account_id', 'old_values', 'new_values', 'metadata', 'ip_address', 'user_agent', 'request_id'])]
#[RouteKey('uuid')]
class AuditLog extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Audit log entries are immutable.'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => AuditEventEnum::class,
            'old_values' => 'array',
            'new_values' => 'array',
            'metadata' => 'array',
        ];
    }

    /**
     * Includes soft-deleted accounts, so an entry keeps its name after the person has left.
     */
    public function actor(): MorphTo
    {
        return $this->morphTo()->withTrashed();
    }

    public function clientAccount(): BelongsTo
    {
        return $this->belongsTo(ClientAccount::class)->withTrashed();
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Staff with the permission see everything. A customer sees their own actions, what the other
     * members did on a joint or institutional account they share, and the sign-in activity of joint
     * co-holders. What a co-member does on their other accounts stays private to them.
     */
    #[Scope]
    protected function visibleTo(Builder $query, Admin|Customer $actor): void
    {
        if ($actor->can(PermissionEnum::AUDIT_LOGS_VIEW->value)) {
            return;
        }

        if (! $actor instanceof Customer) {
            $query->whereRaw('1 = 0');

            return;
        }

        $accounts = $actor->clientAccounts()->get();
        $sharedAccountIds = $accounts->whereIn('type', ClientAccountTypeEnum::sharingActivity())->modelKeys();
        $jointAccountIds = $accounts->filter(fn (ClientAccount $account): bool => $account->type->sharesSignInActivity())->modelKeys();

        $query->where('actor_type', $actor->getMorphClass())
            ->where(fn (Builder $query) => $query
                ->where('actor_id', $actor->getKey())
                ->orWhereIn('client_account_id', $sharedAccountIds)
                ->orWhere(fn (Builder $query) => $query
                    ->whereIn('event', AuditEventEnum::signInActivity())
                    ->whereIn('actor_id', Customer::query()
                        ->whereHas('clientAccounts', fn (Builder $query) => $query->whereKey($jointAccountIds))
                        ->select('id'))));
    }
}
