<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class EmailVerificationController extends Controller
{
    public function notice(): Response
    {
        return Inertia::render('Auth/VerifyEmail');
    }

    public function verify(Request $request): RedirectResponse
    {
        // The user clicks the e-mail link while logged out, so the target user
        // is resolved from the signed route parameters (framework pattern).
        $user = User::query()->findOrFail((string) $request->route('id'));

        if (! hash_equals(sha1($user->getEmailForVerification()), (string) $request->route('hash'))) {
            abort(403);
        }

        if ($user->hasVerifiedEmail()) {
            // TODO(funnel): switch to route('funnel.index') when T14 lands.
            return redirect()->to('/funnel')
                ->with('status', 'E-mail já verificado.');
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        Auth::login($user);

        // TODO(funnel): switch to route('funnel.index') when T14 lands.
        return redirect()->to('/funnel')
            ->with('status', 'E-mail verificado com sucesso!');
    }

    public function resend(Request $request): RedirectResponse
    {
        $user = $request->user();

        // The `auth` middleware guarantees an authenticated user; the guard
        // only narrows the static type.
        if ($user === null) {
            abort(401);
        }

        $user->sendEmailVerificationNotification();

        return back()->with('status', 'Novo link de verificação enviado!');
    }
}
