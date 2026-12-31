<?php

namespace App\Services\Profile;

use App\Enums\AuditEventEnum;
use App\Enums\TransactionStatusEnum;
use App\Enums\TransactionTypeEnum;
use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\Customer;
use App\Models\Media;
use App\Models\Transaction;
use App\Services\AuditLog\AuditLogService;
use App\Services\BaseService;
use App\Services\Media\MediaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The details admins and customers keep about themselves. MFA and other preferences are in
 * SettingService.
 */
class ProfileService extends BaseService
{
    public function __construct(
        private readonly MediaService $mediaService,
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Changes only the keys in `$data`. A replaced photo stays among the user's files, because they
     * may use it elsewhere.
     *
     * @param  array{first_name?: string, last_name?: string, phone?: string, country?: string, avatar_id?: string|null}  $data
     */
    public function update(Admin|Customer $account, array $data): Admin|Customer
    {
        return $this->transaction(function () use ($account, $data): Admin|Customer {
            $account = $this->lock($account);
            $old = $this->snapshot($account);
            $account->fill(collect($data)->only(['first_name', 'last_name', 'phone', 'country'])->all());

            if (array_key_exists('avatar_id', $data)) {
                $account->avatar()->associate($data['avatar_id'] === null ? null : Media::query()->where('uuid', $data['avatar_id'])->firstOrFail());
            }

            if ($account instanceof Customer && $account->isDirty('phone')) {
                $account->phone_verified_at = null;
            }

            if ($account->isDirty()) {
                $account->save();
                $this->auditLogService->record(AuditEventEnum::PROFILE_UPDATED, $account, $old, $this->snapshot($account), actor: $account);
            }

            return $this->loadDetails($account);
        });
    }

    /**
     * Closes a customer's account and ends every session. The record and private files are kept, as
     * the law asks for identity and transaction records; public files, such as the photo, go.
     */
    public function delete(Customer $customer): void
    {
        $this->transaction(function () use ($customer): void {
            $customer = $this->lock($customer);

            if ($this->transactionsOf($customer)->whereIn('status', [TransactionStatusEnum::PENDING, TransactionStatusEnum::PROCESSING])->exists()) {
                throw new ApiException('You have a transaction in progress. Wait until it is finished before deleting your account.', 422);
            }

            if ($this->hasMoney($customer)) {
                throw new ApiException('You still have money in your account. Withdraw it before deleting your account.', 422);
            }

            $customer->tokens()->delete();
            $this->auditLogService->record(AuditEventEnum::CUSTOMER_DELETED, $customer, actor: $customer);
            $customer->delete();
        });

        // Outside the transaction, because it calls Cloudinary. The account is closed either way.
        Media::query()->whereMorphedTo('uploader', $customer)->where('is_public', true)->get()
            ->each(fn (Media $media) => rescue(fn () => $this->mediaService->delete($customer, $media)));
    }

    public function loadDetails(Admin|Customer $account): Admin|Customer
    {
        return $account->load($account instanceof Admin ? ['roles', 'avatar'] : ['avatar']);
    }

    /**
     * Completed deposits less completed withdrawals. That is all their money while customers cannot
     * invest here; once the ERP is connected, ask it for the cash and holdings instead, because
     * gains and losses are not in our transactions.
     */
    private function hasMoney(Customer $customer): bool
    {
        return $this->transactionsOf($customer)
            ->where('status', TransactionStatusEnum::COMPLETED)
            ->get(['type', 'currency', 'amount', 'amount_paid'])
            ->groupBy('currency')
            ->contains(fn (Collection $transactions): bool => $transactions->sum(fn (Transaction $transaction): int => match ($transaction->type) {
                TransactionTypeEnum::DEPOSIT => $transaction->amount_paid ?? $transaction->amount,
                TransactionTypeEnum::WITHDRAWAL => -$transaction->amount,
            }) > 0);
    }

    /**
     * Their own, and those of accounts they share: money a joint holder paid in is theirs too.
     *
     * @return Builder<Transaction>
     */
    private function transactionsOf(Customer $customer): Builder
    {
        return Transaction::query()->where(fn (Builder $query) => $query
            ->where('customer_id', $customer->getKey())
            ->orWhereIn('client_account_id', $customer->clientAccounts()->select('client_accounts.id')));
    }

    private function lock(Admin|Customer $account): Admin|Customer
    {
        return $account->newQuery()->lockForUpdate()->findOrFail($account->getKey());
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Admin|Customer $account): array
    {
        return [
            ...$account->only($account instanceof Customer ? ['phone', 'country'] : ['first_name', 'last_name', 'phone']),
            'avatar' => $account->avatar?->uuid,
        ];
    }
}
