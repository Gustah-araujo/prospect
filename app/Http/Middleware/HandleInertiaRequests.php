<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\Theme;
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

        // Interface theme preference shared with the UI (light/dark/system).
        $shared['theme'] = $user instanceof User ? $user->theme : Theme::System->value;

        // CONF-02: base shared props — the read-only gate state the UI uses
        // to route the user to the configuration flow, and the badge count.
        $shared['agent_config'] = [
            'complete' => $user instanceof User && AgentConfigService::isComplete($user),
        ];
        $shared['unread_notifications_count'] = $user instanceof User
            ? $user->unreadNotifications()->count()
            : 0;

        // WA-02: whether a global phone override is configured. The card uses
        // it to decide if "Contactar" is available for a lead whose contact has
        // no phone — the override replaces the destination number.
        $shared['whatsapp'] = [
            'phone_override_configured' => config('whatsapp.phone_override') !== null,
        ];

        $shared['status'] = session('status');
        $shared['flash'] = [
            'success' => session('success'),
            'error' => session('error'),
        ];

        return $shared;
    }
}
