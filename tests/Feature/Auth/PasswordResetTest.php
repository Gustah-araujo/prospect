<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private const GENERIC_LINK_SENT_STATUS =
        'Se o e-mail informado estiver cadastrado, enviaremos um link de redefinição de senha.';

    public function test_forgot_password_screen_can_be_rendered(): void
    {
        $this->get(route('password.request'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                // Component file itself is delivered by T11; assert the name only.
                ->component('Auth/ForgotPassword', false));
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $response = $this->post(route('password.email'), [
            'email' => $user->email,
        ]);

        // Generic feedback regardless of the broker status (no user enumeration).
        $response->assertRedirect()
            ->assertSessionHas('status', self::GENERIC_LINK_SENT_STATUS);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $this->assertNotNull($notification->token);

            // The e-mail link must target the `password.reset` route with the token.
            $this->assertSame(
                route('password.reset', ['token' => $notification->token, 'email' => $user->email]),
                $notification->toMail($user)->actionUrl,
            );

            return true;
        });
    }

    public function test_reset_password_link_always_succeeds_for_unknown_email(): void
    {
        Notification::fake();

        $response = $this->post(route('password.email'), [
            'email' => 'nobody@example.com',
        ]);

        // Same generic success feedback: unknown e-mails must not be enumerable.
        $response->assertRedirect()
            ->assertSessionHas('status', self::GENERIC_LINK_SENT_STATUS);

        Notification::assertNothingSent();
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'password' => 'old-password-8',
            'remember_token' => null,
        ]);

        $this->post(route('password.email'), ['email' => $user->email]);

        $token = '';
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$token): bool {
            $token = $notification->token;

            return true;
        });

        $response = $this->post(route('password.update'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'new-password-8',
            'password_confirmation' => 'new-password-8',
        ]);

        $response->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Sua senha foi redefinida com sucesso!');

        $user->refresh();

        $this->assertTrue(Hash::check('new-password-8', $user->password));

        // The broker deletes the used token...
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        // ... and rotating the remember token invalidates persistent sessions.
        $this->assertNotNull($user->remember_token);
    }

    public function test_password_cannot_be_reset_with_invalid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create(['password' => 'old-password-8']);

        $this->post(route('password.email'), ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);

        $response = $this->post(route('password.update'), [
            'token' => 'invalid-token',
            'email' => $user->email,
            'password' => 'new-password-8',
            'password_confirmation' => 'new-password-8',
        ]);

        $response->assertRedirect()
            ->assertSessionHasErrors(['password']);

        $user->refresh();

        $this->assertTrue(Hash::check('old-password-8', $user->password));
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        $this->get(route('password.reset', ['token' => 'some-token', 'email' => 'user@example.com']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                // Component file itself is delivered by T11; assert the name only.
                ->component('Auth/ResetPassword', false)
                ->has('token')
                ->has('email'));
    }
}
