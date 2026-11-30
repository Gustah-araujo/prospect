<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Resources\UserResource;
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

        $shared['status'] = session('status');
        $shared['flash'] = [
            'success' => session('success'),
            'error' => session('error'),
        ];

        return $shared;
    }
}
