<?php

use App\Http\Middleware\EnsureDashboardUnlocked;
use App\Http\Middleware\EnsureParentOwnsStudent;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\InitializeTenancy;
use App\Http\Middleware\PlanGate;
use App\Http\Middleware\SetActiveSchool;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(HandleCors::class);
        $middleware->throttleApi();

        // This backend has no `login` route. Laravel builds the redirect target
        // while constructing the AuthenticationException, so route('login') threw
        // RouteNotFoundException first and the guest saw a 500 instead of the JSON
        // 401 configured below. Returning null skips the redirect entirely.
        $middleware->redirectGuestsTo(fn () => null);
        // InitializeTenancy must run first: it switches the DB connection
        // to the tenant database before any auth or query runs.
        // We pin it in the priority list BEFORE AuthenticatesRequests so that
        // Laravel's middleware priority sorter does not move auth:sanctum ahead of it.
        $middleware->priority([
            \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            InitializeTenancy::class,
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
            \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
            \Illuminate\Contracts\Session\Middleware\AuthenticatesSessions::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \Illuminate\Auth\Middleware\Authorize::class,
        ]);
        $middleware->appendToGroup('api', InitializeTenancy::class);
        $middleware->appendToGroup('api', SetActiveSchool::class);
        $middleware->appendToGroup('api', EnsureUserIsActive::class);
        $middleware->alias([
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
            'parent.owns_student' => EnsureParentOwnsStudent::class,
            'dashboard.unlocked' => EnsureDashboardUnlocked::class,
            'plan' => PlanGate::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Always return JSON 401 for API routes — never redirect to "login"
        $exceptions->render(function (AuthenticationException $e, $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
        });
    })->create();
