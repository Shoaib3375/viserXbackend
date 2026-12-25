<?php

use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\RejectCrossSiteRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->prependToGroup('api', ForceJsonResponse::class);

        // Refuse cross-site requests before authentication and rate limiting run.
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: RejectCrossSiteRequests::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API clients always get JSON errors, including for unknown /api routes,
        // which fail before any route middleware runs.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e): bool => $request->is('api', 'api/*') || $request->expectsJson()
        );

        // Laravel's default 404 message names the model class and the id; keep it generic.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api', 'api/*')) {
                return response()->json(['message' => 'Resource not found.'], 404);
            }
        });
    })->create();
