<?php

use App\Http\Controllers\ApiDocumentationController;
use App\Http\Controllers\HealthController;
use App\Http\Middleware\AttachRequestId;
use App\Http\Middleware\EnsureEnvironment;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PreventAuthenticatedResponseCaching;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // Route dokumentasi API (Swagger UI + OpenAPI) hanya didaftarkan pada
        // environment local agar tidak pernah hidup di production.
        then: function (): void {
            // FT-21: health check terpisah tanpa middleware session/auth.
            Route::get('/health/live', [HealthController::class, 'live'])->name('health.live');
            Route::get('/health/ready', [HealthController::class, 'ready'])->name('health.ready');

            Route::middleware('env:local')->group(function (): void {
                Route::get('/docs/api', [ApiDocumentationController::class, 'ui'])->name('docs.ui');
                Route::get('/docs/api/openapi.yaml', [ApiDocumentationController::class, 'spec'])->name('docs.openapi');
            });
        },
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // P0: batasi header proxy yang dipercaya hanya ke 4 header standar;
        // daftar IP/CIDR dibaca dari `config('trustedproxy.proxies')` (TRUSTED_PROXIES).
        $middleware->trustProxies(
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        $middleware->prepend(AttachRequestId::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
            PreventAuthenticatedResponseCaching::class,
        ]);

        $middleware->alias([
            'permission' => EnsurePermission::class,
            'active' => EnsureUserIsActive::class,
            'env' => EnsureEnvironment::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
