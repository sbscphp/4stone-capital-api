<?php

namespace App\Models;

use App\Enums\ClientAccountTypeEnum;
use Database\Factories\ClientAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * The investing entity. A customer is a login; they own records through the accounts they belong to.
 */
#[Fillable(['type'])]
#[Hidden(['id'])]
#[RouteKey('uuid')]
class ClientAccount extends Model
{
    /** @use HasFactory<ClientAccountFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    /**
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => ClientAccountTypeEnum::class];
    }

    /**
     * Joint holders and corporate signatories.
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'client_account_members')->withTimestamps();
    }

    /**
     * Ids of the customers whose sign-in activity the given member may see in this account.
     *
     * @return array<int, int>
     */
    public function signInActivityMemberIds(Customer $viewer): array
    {
        return $this->type->sharesSignInActivity() ? $this->members()->allRelatedIds()->all() : [$viewer->getKey()];
    }

    public function hasMember(Customer $customer): bool
    {
        return $this->members()->whereKey($customer->getKey())->exists();
    }
}
