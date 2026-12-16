<?php

use App\Http\Middleware\EnsureAgentConfigComplete;
use App\Http\Middleware\EnsureTestingRoutesEnabled;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'agent.config' => EnsureAgentConfigComplete::class,
            'testing.routes' => EnsureTestingRoutesEnabled::class,
        ]);

        // The Evolution webhook is public and signed by the X-Webhook-Token
        // header, so it must bypass the CSRF guard.
        $middleware->validateCsrfTokens(except: ['webhooks/evolution']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
