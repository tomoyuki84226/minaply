<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureAuthenticatedUserIsNotDeleted;
use App\Http\Middleware\EnsureBrowserId;
use App\Http\Middleware\EnsureTestLoginIsEnabled;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignRequestId::class);
        $middleware->statefulApi();
        $middleware->web(append: [
            EnsureBrowserId::class,
            EnsureAuthenticatedUserIsNotDeleted::class,
        ]);
        $middleware->api(append: [
            EnsureBrowserId::class,
        ]);
        $middleware->prependToPriorityList(
            [ThrottleRequests::class, ThrottleRequestsWithRedis::class],
            EnsureBrowserId::class,
        );

        $middleware->alias([
            'user.not-deleted' => EnsureAuthenticatedUserIsNotDeleted::class,
            'test-login.enabled' => EnsureTestLoginIsEnabled::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
