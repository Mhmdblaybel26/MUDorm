<?php

use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureSetupComplete;
use App\Http\Middleware\PublicEntrance;
use App\Support\ApiError;
use App\Support\FormErrors;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Env;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

// Apache on Windows runs PHP in threads that share one process environment, so
// putenv() makes .env loading unreliable when several requests arrive at once
// (a request could start without its .env values). Each request keeps them in its
// own $_ENV / $_SERVER instead. In production, `php artisan config:cache` also
// removes the need to read .env on every request.
Env::disablePutenv();

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
            'active' => EnsureAccountActive::class,
            'setup.complete' => EnsureSetupComplete::class,
            'password.changed' => EnsurePasswordChanged::class,
        ]);
        // Requests from the public website through the tunnel (see the class).
        $middleware->append(PublicEntrance::class);
        // Every API request is rate limited (limits in AppServiceProvider).
        $middleware->throttleApi();
        // The API never redirects to a log-in page; it answers 401 instead.
        $middleware->redirectGuestsTo(fn () => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Refused requests are expected answers, not errors to log.
        $exceptions->dontReport([ApiError::class, FormErrors::class]);
        $exceptions->render(fn (ApiError $e) => response()->json($e->toArray(), $e->status));
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Please sign in again.', 'code' => 'unauthenticated'], 401);
            }
        });
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') && $e->getPrevious() instanceof ModelNotFoundException) {
                return response()->json(['message' => 'This record does not exist (it may have been deleted).', 'code' => 'notFound'], 404);
            }
        });
    })->create();
