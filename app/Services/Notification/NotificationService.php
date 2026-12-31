<?php

namespace App\Services\Notification;

use App\Models\Admin;
use App\Models\Customer;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;

/**
 * The in-app notifications of the signed-in user. Everything starts from their own relation, so
 * nobody reaches someone else's.
 */
class NotificationService extends BaseService
{
    /**
     * @param  array{is_read?: string|null, from?: string|null, to?: string|null, per_page?: int|null}  $filters
     * @return LengthAwarePaginator<int, DatabaseNotification>
     */
    public function paginate(Admin|Customer $account, array $filters): LengthAwarePaginator
    {
        $query = $account->notifications()->getQuery()
            ->when(isset($filters['is_read']), fn (Builder $query) => $query->whereNull('read_at', not: filter_var($filters['is_read'], FILTER_VALIDATE_BOOLEAN)));

        $this->applyDateRange($query, $filters);

        return $this->paginateQuery($query, $filters);
    }

    public function unreadCount(Admin|Customer $account): int
    {
        return $account->unreadNotifications()->count();
    }

    public function markAsRead(Admin|Customer $account, string $id): DatabaseNotification
    {
        $notification = $account->notifications()->findOrFail($id);
        $notification->markAsRead();

        return $notification;
    }

    public function markAllAsRead(Admin|Customer $account): void
    {
        $account->unreadNotifications()->update(['read_at' => now()]);
    }
}
