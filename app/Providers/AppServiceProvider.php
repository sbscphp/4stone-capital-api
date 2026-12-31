<?php

namespace App\Providers;

use App\Enums\RoleEnum;
use App\Enums\UserTypeEnum;
use App\Models\Admin;
use App\Models\Customer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $this->configureAuthentication();
        $this->configureAuthorization();
        $this->configureRateLimiting();
    }

    /**
     * The password policy, and the idle timeout that Sanctum has no setting for.
     */
    private function configureAuthentication(): void
    {
        Password::defaults(fn (): Password => Password::min(8)->mixedCase()->numbers()->symbols()->uncompromised());

        Sanctum::authenticateAccessTokensUsing(function (PersonalAccessToken $token, bool $isValid): bool {
            $account = $token->tokenable;

            if (! $isValid || ! ($account instanceof Admin || $account instanceof Customer)) {
                return false;
            }

            $idleMinutes = config('auth.tokens.'.UserTypeEnum::forAccount($account)->value.'.idle');

            return $idleMinutes === null || ($token->last_used_at ?? $token->created_at)->gt(now()->subMinutes($idleMinutes));
        });
    }

    /**
     * Super admins pass every gate and policy. Returning null (not false) for everyone else
     * lets spatie's permission check and the policies decide.
     */
    private function configureAuthorization(): void
    {
        Gate::before(
            fn (mixed $user): ?bool => $user instanceof Admin && $user->hasRole(RoleEnum::SUPER_ADMIN->value) ? true : null,
        );
    }

    /**
     * Named limiters used in routes/api/v1/*. An undefined named limiter would block every request.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)
            ->by($request->user() ? $request->user()::class.':'.$request->user()->getKey() : $request->ip()));

        // Apart from `api`, so moving a calculator's sliders does not use up the visitor's page loads.
        RateLimiter::for('calculators', fn (Request $request): Limit => Limit::perMinute(120)->by($request->ip()));

        // Forms anyone may send: enough for a person or a small office, too little for a bot.
        RateLimiter::for('forms', fn (Request $request): array => [
            Limit::perMinute(5)->by('minute|'.$request->ip()),
            Limit::perHour(30)->by('hour|'.$request->ip()),
        ]);

        // Per account and IP, plus a wider per-IP limit against trying many accounts from one place.
        RateLimiter::for('auth', function (Request $request): array {
            $email = $request->input('email');
            $account = $request->user()
                ? $request->user()::class.':'.$request->user()->getKey()
                : Str::lower(is_string($email) ? trim($email) : '');

            return [
                Limit::perMinute(10)->by($request->path().'|'.$account.'|'.$request->ip()),
                Limit::perMinute(60)->by('ip|'.$request->ip()),
            ];
        });

        RateLimiter::for('webhooks', fn (Request $request): Limit => Limit::perMinute(300)->by($request->ip()));
    }
}
