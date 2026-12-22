<?php

namespace App\Services\AuditLog;

use App\Enums\AuditEventEnum;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Supports\Redactor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Context;

/**
 * Writes the append-only audit trail. Call it inside the same DB transaction as the change it
 * records, so a change is never committed without its audit entry. Values are redacted first.
 *
 * The actor defaults to the authenticated admin or customer; system work (webhooks, jobs,
 * commands) records a null actor with `metadata.source` saying where it came from.
 */
class AuditLogService
{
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
            'old_values' => $oldValues === [] ? null : Redactor::redact($oldValues),
            'new_values' => $newValues === [] ? null : Redactor::redact($newValues),
            'metadata' => $metadata === [] ? null : Redactor::redact($metadata),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 512) : null,
            'request_id' => Context::get('request_id'),
        ]);
    }

    private function currentActor(): Admin|Customer|null
    {
        $user = auth('sanctum')->user();

        return $user instanceof Admin || $user instanceof Customer ? $user : null;
    }
}
