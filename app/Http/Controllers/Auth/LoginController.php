<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Services\AgentConfigService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();

        // The authenticate() call above guarantees an authenticated
        // user; the null check only narrows the static type.
        if ($user === null) {
            abort(401);
        }

        // ONB-01.1: the chat OPENS on login — a pending agent config
        // wins over the intended/default landing (intended is ignored
        // on purpose for pending users).
        if (! AgentConfigService::isComplete($user)) {
            return redirect()->route('onboarding.show');
        }

        // TODO(funnel): switch to route('funnel.index') once the funnel ships (T14/T17).
        return redirect()->intended('/funnel');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
