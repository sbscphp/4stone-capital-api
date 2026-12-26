<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use App\Services\Auth\AuthService;
use Symfony\Component\HttpFoundation\Response;

/**
 * The reverse of EnsureMfaVerified: lets only the limited token through to the MFA step.
 */
class EnsureMfaPending
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(
            $request->user()->tokenCan(AuthService::FULL_ACCESS),
            Response::HTTP_FORBIDDEN,
            'Multi-factor authentication is already complete.'
        );

        return $next($request);
    }
}
