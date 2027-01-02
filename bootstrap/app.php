<?php

use App\Http\Middleware\EnsureAppBuildSupported;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HasAccess;
use App\Http\Middleware\RequireTwoFactor;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->redirectUsersTo(fn () => home_for());

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'has_access' => HasAccess::class,
            'two_factor' => RequireTwoFactor::class,
            'app.build' => EnsureAppBuildSupported::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        /* 403 in the panel renders the Inertia Forbidden page (with layout), as in med-expo. */
        $exceptions->respond(function (SymfonyResponse $response, Throwable $e, Request $request) {
            if ($response->getStatusCode() === 403 && ! $request->is('api/*') && ! $request->expectsJson() && $request->user()) {
                return Inertia::render('Error/Forbidden', forbidden_page_props($request->user(), $request))
                    ->toResponse($request)
                    ->setStatusCode(403);
            }

            return $response;
        });
    })->create();
