<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        JsonResource::withoutWrapping();
    }

    public function boot(): void
    {
        // One 20-turns/minute bucket per user for every assistant chat
        // endpoint — onboarding, config-adjustment and the testing-only lead
        // simulator (see routes/web.php): a named limiter is what makes the
        // routes share it, keyed by user id.
        RateLimiter::for('onboarding-chat', function (Request $request): Limit {
            return Limit::perMinute(20)->by($request->user()?->id ?: $request->ip());
        });
    }
}
