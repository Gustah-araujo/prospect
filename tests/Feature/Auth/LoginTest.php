<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                // Component file itself is delivered by T9; assert the name only.
                ->component('Auth/Login', false));
    }

    public function test_users_can_authenticate(): void
    {
        $user = User::factory()->create([
            'email' => 'gustavo@example.com',
            'password' => 'super-secret-8',
        ]);

        $response = $this->post(route('login'), [
            'email' => 'gustavo@example.com',
            'password' => 'super-secret-8',
        ]);

        $response->assertRedirect('/funnel');
        $this->assertAuthenticatedAs($user);
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        User::factory()->create([
            'email' => 'gustavo@example.com',
            'password' => 'super-secret-8',
        ]);

        $response = $this->post(route('login'), [
            'email' => 'gustavo@example.com',
            'password' => 'wrong-password',
        ]);

        // Single generic message for any wrong credential (no user enumeration).
        $response->assertInvalid(['email' => __('auth.failed')]);
        $this->assertGuest();
    }

    public function test_users_are_rate_limited(): void
    {
        User::factory()->create([
            'email' => 'gustavo@example.com',
            'password' => 'super-secret-8',
        ]);

        foreach (range(1, 5) as $attempt) {
            $this->post(route('login'), [
                'email' => 'gustavo@example.com',
                'password' => 'wrong-password-'.$attempt,
            ])->assertInvalid('email');
        }

        // Sixth attempt is locked out...
        $this->post(route('login'), [
            'email' => 'gustavo@example.com',
            'password' => 'wrong-password-6',
        ])
            ->assertSessionHasErrors('email');

        $lockoutMessage = session('errors')->get('email')[0];
        $this->assertStringContainsString('Muitas tentativas', $lockoutMessage);

        // ...and even the correct credentials stay locked out.
        $this->post(route('login'), [
            'email' => 'gustavo@example.com',
            'password' => 'super-secret-8',
        ])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }
}
