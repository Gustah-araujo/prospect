<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueue as ShouldQueueContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                // Component file itself is delivered by T8; assert the name only.
                ->component('Auth/Register', false));
    }

    public function test_new_users_can_register(): void
    {
        Notification::fake();

        $response = $this->post(route('register'), [
            'name' => 'Gustavo Silva',
            'email' => 'gustavo@example.com',
            'password' => 'super-secret-8',
            'password_confirmation' => 'super-secret-8',
        ]);

        $user = User::query()->where('email', 'gustavo@example.com')->first();

        $this->assertNotNull($user);
        $response->assertRedirect('/verify-email')
            ->assertSessionHas('status', 'Cadastro criado! Verifique seu e-mail.');

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas('users', [
            'name' => 'Gustavo Silva',
            'email' => 'gustavo@example.com',
            'email_verified_at' => null,
        ]);
    }

    public function test_registration_sends_queued_verification_email(): void
    {
        Queue::fake();

        $this->post(route('register'), [
            'name' => 'Gustavo Silva',
            'email' => 'gustavo@example.com',
            'password' => 'super-secret-8',
            'password_confirmation' => 'super-secret-8',
        ]);

        $user = User::query()->where('email', 'gustavo@example.com')->first();

        Queue::assertPushed(SendQueuedNotifications::class, function (SendQueuedNotifications $job) use ($user): bool {
            $notifiables = $job->notifiables;

            return $job->notification instanceof VerifyEmail
                && $job->notification instanceof ShouldQueueContract
                && $notifiables->contains('id', $user->id);
        });
    }

    public function test_registration_fails_with_duplicate_email(): void
    {
        Notification::fake();

        User::factory()->create(['email' => 'taken@example.com']);

        $response = $this->post(route('register'), [
            'name' => 'Gustavo Silva',
            'email' => 'taken@example.com',
            'password' => 'super-secret-8',
            'password_confirmation' => 'super-secret-8',
        ]);

        $response->assertInvalid(['email' => 'Este e-mail já está em uso.']);
        $this->assertGuest();
    }

    public function test_registration_fails_with_weak_password(): void
    {
        Notification::fake();

        $response = $this->post(route('register'), [
            'name' => 'Gustavo Silva',
            'email' => 'gustavo@example.com',
            'password' => 'short',
            'password_confirmation' => 'short',
        ]);

        $response->assertInvalid(['password' => 'A senha deve ter no mínimo 8 caracteres.']);
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'gustavo@example.com']);
    }
}
