<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Services\Auth\AuthService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses the limited token handed out between the password and the MFA code. Every signed-in
 * route group needs this: `auth:sanctum` alone accepts that token.
 */
class EnsureMfaVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(
            $request->user()->tokenCan(AuthService::FULL_ACCESS),
            Response::HTTP_FORBIDDEN,
            'Multi-factor authentication is not complete.'
        );

        return $next($request);
    }
}
