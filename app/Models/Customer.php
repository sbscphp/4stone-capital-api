<?php

namespace App\Models;

use App\Enums\AccountStatusEnum;
use App\Enums\UserTypeEnum;
use App\Models\Concerns\HasAvatar;
use App\Models\Concerns\HasMfa;
use App\Notifications\Auth\ResetPasswordNotification;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * A person who logs in to the customer portal. Customers hold no roles or permissions:
 * what they can reach is decided by ownership in policies and `visibleTo()` scopes.
 */
#[Fillable(['first_name', 'middle_name', 'last_name', 'email', 'phone', 'country', 'password', 'status'])]
#[Hidden(['id', 'avatar_id', 'password', 'two_factor_secret', 'two_factor_recovery_codes'])]
#[RouteKey('uuid')]
class Customer extends Authenticatable
{
    /** @use HasFactory<CustomerFactory> */
    use HasApiTokens, HasAvatar, HasFactory, HasMfa, HasUuids, Notifiable, SoftDeletes;

    /**
     * Mirrors the column default, so a new account has a value before it is reloaded.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['is_mfa_enabled' => false];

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
        return [
            'password' => 'hashed',
            'status' => AccountStatusEnum::class,
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'is_mfa_enabled' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * The investing accounts this person holds or signs for.
     */
    public function clientAccounts(): BelongsToMany
    {
        return $this->belongsToMany(ClientAccount::class, 'client_account_members')->withTimestamps();
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token, UserTypeEnum::CUSTOMER));
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim(implode(' ', array_filter([$this->first_name, $this->middle_name, $this->last_name]))));
    }
}
