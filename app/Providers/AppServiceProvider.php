<?php

namespace App\Providers;

use App\Enums\RoleEnum;
use App\Models\Admin;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $this->configureAuthorization();
        $this->configureRateLimiting();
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

        RateLimiter::for('webhooks', fn (Request $request): Limit => Limit::perMinute(300)->by($request->ip()));
    }
}
