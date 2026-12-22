<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gives every API request one id — the caller's X-Request-ID when it is a sane value, otherwise a
 * fresh UUID — shared by the response envelope, the logs (Context is added to every log entry)
 * and the audit trail. The id is echoed back in the X-Request-ID response header.
 */
class AssignRequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $incoming = (string) $request->header('X-Request-ID');
        $requestId = preg_match('/^[A-Za-z0-9\-_]{8,64}$/', $incoming) ? $incoming : (string) Str::uuid();

        Context::add('request_id', $requestId);

        $response = $next($request);
        $response->headers->set('X-Request-ID', $requestId);

        return $response;
    }
}
