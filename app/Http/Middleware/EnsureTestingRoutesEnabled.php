<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Testing routes gate (T4): `/testing/*` answers 404 unless
 * `testing_routes.enabled` is on — in production the routes behave as if
 * they never existed.
 *
 * Config-based (not boot-conditional) on purpose: feature tests swap the
 * flag in-process via `config(['testing_routes.enabled' => false])`.
 */
class EnsureTestingRoutesEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('testing_routes.enabled')) {
            abort(404);
        }

        return $next($request);
    }
}
