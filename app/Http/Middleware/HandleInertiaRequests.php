<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AgentConfigService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        $user = $request->user();
        $shared = parent::share($request);

        $shared['auth'] = [
            'user' => $user ? (new UserResource($user))->resolve() : null,
        ];

        // CONF-02: base shared props — the read-only gate state the UI uses
        // to route the user to the configuration flow, and the badge count.
        $shared['agent_config'] = [
            'complete' => $user instanceof User && AgentConfigService::isComplete($user),
        ];
        $shared['unread_notifications_count'] = $user instanceof User
            ? $user->unreadNotifications()->count()
            : 0;

        $shared['status'] = session('status');
        $shared['flash'] = [
            'success' => session('success'),
            'error' => session('error'),
        ];

        return $shared;
    }
}
