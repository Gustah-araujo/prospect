<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Shared auth data (T3): `auth.user` is exposed to every Inertia page.
 * Asserted on routes that actually render Inertia components — the root
 * redirects (TD8), so it uses /login (guest) and /verify-email (auth).
 */
class SharedAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_is_shared_as_user_resource(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('verification.notice'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/VerifyEmail')
                ->where('auth.user.id', $user->id)
                ->where('auth.user.name', $user->name)
                ->where('auth.user.email', $user->email)
                ->where('auth.user.email_verified_at', $user->email_verified_at?->toISOString()));
    }

    public function test_guest_gets_null_user(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/Login')
                ->where('auth.user', null));
    }
}
