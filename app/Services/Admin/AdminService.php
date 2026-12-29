<?php

namespace App\Services\Admin;

use App\Enums\AccountStatusEnum;
use App\Enums\AuditEventEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\Role;
use App\Notifications\Admin\AdminInvitationNotification;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Back-office staff: invite, edit, activate and deactivate.
 *
 * An invited admin is PENDING until they set a password through the emailed link, and only that
 * link can end PENDING. The link's token is stored hashed, works once and expires.
 */
class AdminService extends BaseService
{
    public function __construct(private readonly AuditLogService $auditLogService) {}

    /**
     * @param  array{search?: string|null, status?: string|null, role?: string|null, from?: string|null, to?: string|null, sort?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, Admin>
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $query = Admin::query()
            ->with(['roles', 'avatar'])
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['role'] ?? null, fn (Builder $query, string $role) => $query->whereHas('roles', fn (Builder $query) => $query->where('name', $role)));

        $this->applySearch($query, $filters['search'] ?? null, ['first_name', 'last_name', 'email', 'phone']);
        $this->applyDateRange($query, $filters);
        $this->applySort($query, $filters, ['first_name', 'last_name', 'email', 'created_at', 'last_login_at'])->orderByDesc('id');

        return $this->paginateQuery($query, $filters);
    }

    /**
     * Creates the account and emails the invitation.
     *
     * @param  array{first_name: string, last_name: string, email: string, phone: string, role: string}  $data
     */
    public function create(Admin $actor, array $data): Admin
    {
        $role = $this->assignableRole($actor, $data['role']);
        $token = $this->newToken();

        $admin = $this->transaction(function () use ($actor, $data, $role, $token): Admin {
            $admin = new Admin([
                ...Arr::except($data, 'role'),
                'invited_by' => $actor->getKey(),
                'password' => Str::random(40), // unusable placeholder until the invitation is accepted
                'status' => AccountStatusEnum::PENDING,
            ]);
            $this->fillInvitation($admin, $token)->save();
            $admin->syncRoles($role);
            $this->auditLogService->record(AuditEventEnum::ADMIN_INVITED, $admin, newValues: $data, actor: $actor);

            return $admin->load(['roles', 'avatar']);
        });

        $this->sendInvitation($admin, $token);

        return $admin;
    }

    /**
     * Changing the email of a pending admin cancels the link sent to the old address and invites
     * the new one.
     *
     * @param  array{first_name?: string, last_name?: string, email?: string, phone?: string, role?: string}  $data
     */
    public function update(Admin $actor, Admin $admin, array $data): Admin
    {
        $currentRole = $admin->roles->first()?->name;
        $newRole = isset($data['role']) && $data['role'] !== $currentRole ? $this->assignableRole($actor, $data['role']) : null;

        if ($newRole !== null && $admin->is($actor)) {
            throw new ApiException('You cannot change your own role.', 403);
        }

        $token = $this->newToken();

        [$admin, $isReinvited] = $this->transaction(function () use ($actor, $admin, $data, $currentRole, $newRole, $token): array {
            $admin = $this->lock($admin);
            $admin->fill(Arr::except($data, 'role'));

            $new = $admin->getDirty();
            $old = Arr::only($admin->getRawOriginal(), array_keys($new));
            $isReinvited = $admin->status === AccountStatusEnum::PENDING && isset($new['email']);

            if ($newRole !== null) {
                $old['role'] = $currentRole;
                $new['role'] = $newRole->name;
                $admin->syncRoles($newRole);
            }

            if ($isReinvited) {
                $this->fillInvitation($admin, $token);
            }

            $admin->save();

            if ($new !== []) {
                $this->auditLogService->record(AuditEventEnum::ADMIN_UPDATED, $admin, $old, $new, actor: $actor);
            }

            return [$admin->load(['roles', 'avatar']), $isReinvited];
        });

        if ($isReinvited) {
            $this->sendInvitation($admin, $token);
        }

        return $admin;
    }

    /**
     * Deactivates an active admin and activates any other, except a pending one. Deactivating ends
     * every session, so activating again later does not revive an old one.
     */
    public function toggleStatus(Admin $actor, Admin $admin): Admin
    {
        if ($admin->is($actor)) {
            throw new ApiException('You cannot change the status of your own account.', 403);
        }

        return $this->transaction(function () use ($actor, $admin): Admin {
            $admin = $this->lock($admin);

            if ($admin->status === AccountStatusEnum::PENDING) {
                throw new ApiException('This account cannot be activated or deactivated until the invitation is accepted.', 422);
            }

            $old = $admin->status;
            $isDeactivating = $old === AccountStatusEnum::ACTIVE;
            $new = $isDeactivating ? AccountStatusEnum::INACTIVE : AccountStatusEnum::ACTIVE;

            if ($isDeactivating) {
                $admin->tokens()->delete();
            }

            $admin->update(['status' => $new]);
            $this->auditLogService->record(
                $isDeactivating ? AuditEventEnum::ADMIN_DEACTIVATED : AuditEventEnum::ADMIN_ACTIVATED,
                $admin,
                ['status' => $old->value],
                ['status' => $new->value],
                actor: $actor,
            );

            return $admin->load(['roles', 'avatar']);
        });
    }

    /**
     * Replaces the earlier link, expired or not. The cooldown keeps repeated requests from flooding
     * an inbox, as with one-time codes.
     */
    public function resendInvitation(Admin $actor, Admin $admin): Admin
    {
        $token = $this->newToken();

        $admin = $this->transaction(function () use ($actor, $admin, $token): Admin {
            $admin = $this->lock($admin);

            if ($admin->status !== AccountStatusEnum::PENDING) {
                throw new ApiException('This invitation has already been accepted.', 422);
            }

            if ($admin->invitationResendAvailableAt()?->isFuture()) {
                throw new ApiException('An invitation was sent moments ago. Please wait a minute before sending another.', 429);
            }

            $this->fillInvitation($admin, $token)->save();
            $this->auditLogService->record(AuditEventEnum::ADMIN_INVITATION_RESENT, $admin, actor: $actor);

            return $admin->load(['roles', 'avatar']);
        });

        $this->sendInvitation($admin, $token);

        return $admin;
    }

    /**
     * Sets the first password and activates the account. The admin then signs in as usual.
     */
    public function acceptInvitation(#[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password): void
    {
        $this->transaction(function () use ($token, $password): void {
            $admin = Admin::query()
                ->where('invitation_token', $this->hash($token))
                ->where('status', AccountStatusEnum::PENDING)
                ->lockForUpdate()
                ->first();

            if ($admin === null || $admin->isInvitationExpired()) {
                throw new ApiException('This invitation is invalid or has expired. Ask an administrator for a new one.', 422);
            }

            $admin->forceFill([
                'password' => $password,
                'status' => AccountStatusEnum::ACTIVE,
                'invitation_token' => null,
                'invitation_expires_at' => null,
            ])->save();
            $this->auditLogService->record(AuditEventEnum::ADMIN_INVITATION_ACCEPTED, $admin, actor: $admin);
        });
    }

    private function assignableRole(Admin $actor, string $name): Role
    {
        $role = Role::query()->with('permissions')->where('name', $name)->where('guard_name', Role::GUARD)->firstOrFail();
        Gate::forUser($actor)->authorize('assign', $role);

        return $role;
    }

    /**
     * Re-reads the row under a lock, so an edit and the invitation being accepted cannot overlap.
     */
    private function lock(Admin $admin): Admin
    {
        return Admin::query()->lockForUpdate()->findOrFail($admin->getKey());
    }

    private function fillInvitation(Admin $admin, #[\SensitiveParameter] string $token): Admin
    {
        return $admin->forceFill([
            'invitation_token' => $this->hash($token),
            'invitation_sent_at' => now(),
            'invitation_expires_at' => now()->addHours((int) config('auth.invitations.expire_hours')),
        ]);
    }

    private function sendInvitation(Admin $admin, #[\SensitiveParameter] string $token): void
    {
        $admin->notify(new AdminInvitationNotification($token));
    }

    private function newToken(): string
    {
        return Str::random(64);
    }

    private function hash(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }
}
