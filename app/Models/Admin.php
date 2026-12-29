<?php

namespace App\Models;

use App\Enums\AccountStatusEnum;
use App\Enums\UserTypeEnum;
use App\Models\Concerns\HasAvatar;
use App\Models\Concerns\HasMfa;
use App\Notifications\Auth\ResetPasswordNotification;
use Carbon\CarbonInterface;
use Database\Factories\AdminFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\RouteKey;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

/**
 * Back-office staff member. Access is role/permission based (spatie, guard `admin`).
 */
#[Fillable(['invited_by', 'first_name', 'last_name', 'email', 'phone', 'password', 'status'])]
#[Hidden(['id', 'avatar_id', 'invited_by', 'invitation_token', 'password', 'two_factor_secret', 'two_factor_recovery_codes'])]
#[RouteKey('uuid')]
class Admin extends Authenticatable
{
    /** @use HasFactory<AdminFactory> */
    use HasApiTokens, HasAvatar, HasFactory, HasMfa, HasRoles, HasUuids, Notifiable, SoftDeletes;

    /**
     * Spatie role/permission guard for this model.
     */
    protected $guard_name = 'admin';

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
            'is_mfa_enabled' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'invitation_sent_at' => 'datetime',
            'invitation_expires_at' => 'datetime',
        ];
    }

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'invited_by');
    }

    public function invitationResendAvailableAt(): ?CarbonInterface
    {
        return $this->invitation_sent_at?->copy()->addSeconds((int) config('auth.invitations.resend_seconds'));
    }

    public function isInvitationExpired(): bool
    {
        return $this->invitation_expires_at === null || $this->invitation_expires_at->isPast();
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordNotification($token, UserTypeEnum::ADMIN));
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim("{$this->first_name} {$this->last_name}"));
    }
}
