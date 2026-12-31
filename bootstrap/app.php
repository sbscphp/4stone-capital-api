<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\CachePublicContent;
use App\Http\Middleware\EnsureMfaPending;
use App\Http\Middleware\EnsureMfaVerified;
use App\Http\Middleware\EnsureUserType;
use App\Responsers\JsonResponser;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignRequestId::class);

        $middleware->alias([
            'user.type' => EnsureUserType::class,
            'mfa.verified' => EnsureMfaVerified::class,
            'mfa.pending' => EnsureMfaPending::class,
            'cache.public' => CachePublicContent::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Expected business failures are not bugs: keep them out of the error log.
        $exceptions->dontReport([ApiException::class]);

        // Every API error uses the JsonResponser envelope. Laravel has already turned model-not-found
        // into a 404 and authorization failures into a 403 HttpException by the time these run.
        $exceptions->render(function (ApiException $e, Request $request) {
            return $request->is('api/*') ? JsonResponser::error($e->getMessage(), $e->status) : null;
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $errors = $e->errors();
            $remaining = count($errors, COUNT_RECURSIVE) - count($errors) - 1;
            $message = $e->validator->errors()->first().($remaining > 0 ? " (and {$remaining} more ".str('error')->plural($remaining).')' : '');

            return JsonResponser::error($message, $e->status, $errors);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            return $request->is('api/*') ? JsonResponser::error('Unauthenticated.', 401) : null;
        });

        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $message = match (true) {
                $e->getPrevious() instanceof ModelNotFoundException => 'The requested resource was not found.',
                $e->getStatusCode() === 404 => 'This endpoint does not exist.',
                $e->getMessage() !== '' => $e->getMessage(),
                default => 'The request could not be completed.',
            };

            return JsonResponser::error($message, $e->getStatusCode())->withHeaders($e->getHeaders());
        });

        // Anything else is a bug: reported as usual, shown to the client without internals.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') || app()->hasDebugModeEnabled()) {
                return null;
            }

            return JsonResponser::error('Something went wrong. Please try again or contact support with the request id.', 500);
        });
    })->create();
