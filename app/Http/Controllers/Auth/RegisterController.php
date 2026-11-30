<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class RegisterController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('Auth/Register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $user = User::create($request->validated());

        // Framework listener `SendEmailVerificationNotification` (auto-registered
        // for the Registered event) queues the VerifyEmail notification (TD5).
        event(new Registered($user));

        Auth::login($user);

        // Notice route (`verification.notice`) lands in T5; the redirect already
        // points at its future path.
        return redirect()->to('/verify-email')
            ->with('status', 'Cadastro criado! Verifique seu e-mail.');
    }
}
