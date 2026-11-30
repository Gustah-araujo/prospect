<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\NewPasswordRequest;
use App\Http\Requests\PasswordResetLinkRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetController extends Controller
{
    /**
     * Generic feedback shown for any broker outcome of the reset link request,
     * so unknown e-mails cannot be enumerated.
     */
    private const LINK_SENT_STATUS =
        'Se o e-mail informado estiver cadastrado, enviaremos um link de redefinição de senha.';

    public function request(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    public function email(PasswordResetLinkRequest $request): RedirectResponse
    {
        // Dispatches the queued `App\Notifications\ResetPassword` (TD5) for
        // registered e-mails; `INVALID_USER` only skips the notification.
        Password::sendResetLink($request->only('email'));

        // The broker status is deliberately ignored: success and unknown e-mail
        // get the exact same response (no user enumeration).
        return back()->with('status', self::LINK_SENT_STATUS);
    }

    public function reset(Request $request): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => (string) $request->route('token'),
            'email' => $request->query('email'),
        ]);
    }

    public function update(NewPasswordRequest $request): RedirectResponse
    {
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password): void {
                // The `hashed` cast digests the raw password. Rotating the
                // remember token invalidates persistent (stay logged in)
                // sessions; other-device session teardown beyond that would
                // require Jetstream, which is not part of this stack.
                $user->password = $password;
                $user->setRememberToken(Str::random(60));
                $user->save();
            },
        );

        // The broker already deleted the consumed/expired token row, so the
        // caller only surfaces the failure as a field error.
        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors([
                'password' => 'Este link de redefinição é inválido ou expirou. Solicite um novo.',
            ]);
        }

        return redirect()->route('login')
            ->with('status', 'Sua senha foi redefinida com sucesso!');
    }
}
