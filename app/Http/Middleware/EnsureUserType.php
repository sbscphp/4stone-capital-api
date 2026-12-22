<?php

namespace App\Http\Middleware;

use App\Models\Admin;
use App\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts a route group to one audience: `user.type:admin` or `user.type:customer`.
 * Runs after `auth:sanctum`, which may resolve a token to either model. Also refuses
 * accounts that are no longer active, so suspending an account cuts off existing tokens.
 */
class EnsureUserType
{
    /**
     * @var array<string, class-string>
     */
    private const TYPES = [
        'admin' => Admin::class,
        'customer' => Customer::class,
    ];

    public function handle(Request $request, Closure $next, string $type): Response
    {
        $expected = self::TYPES[$type] ?? throw new \InvalidArgumentException("Unknown user type [{$type}].");

        $user = $request->user();

        abort_unless($user instanceof $expected, Response::HTTP_FORBIDDEN, 'This account cannot access this resource.');
        abort_unless($user->status->canAuthenticate(), Response::HTTP_FORBIDDEN, 'This account is not active.');

        return $next($request);
    }
}
