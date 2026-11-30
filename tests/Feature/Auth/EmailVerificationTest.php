<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\VerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueue as ShouldQueueContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_verification_screen_can_be_rendered(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get(route('verification.notice'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                // Component file itself is delivered by T10; assert the name only.
                ->component('Auth/VerifyEmail', false));
    }

    public function test_email_can_be_verified(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())],
        );

        $this->get($verificationUrl)
            ->assertRedirect('/funnel')
            ->assertSessionHas('status', 'E-mail verificado com sucesso!');

        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        $this->assertAuthenticatedAs($user);
    }

    public function test_email_is_not_verified_with_invalid_hash(): void
    {
        $user = User::factory()->unverified()->create();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1('wrong-email@example.com')],
        );

        $this->get($verificationUrl)->assertForbidden();

        $this->assertFalse($user->refresh()->hasVerifiedEmail());
        $this->assertGuest();
    }

    public function test_already_verified_user_is_redirected(): void
    {
        $user = User::factory()->create();

        $this->assertTrue($user->hasVerifiedEmail());

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->getEmailForVerification())],
        );

        $this->get($verificationUrl)
            ->assertRedirect('/funnel')
            ->assertSessionHas('status', 'E-mail já verificado.');

        $this->assertGuest();
    }

    public function test_resend_verification_notification(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->post(route('verification.send'))
            ->assertRedirect()
            ->assertSessionHas('status', 'Novo link de verificação enviado!');

        Notification::assertSentTo($user, function (VerifyEmail $notification): bool {
            return $notification instanceof ShouldQueueContract;
        });
    }

    public function test_resend_is_rate_limited(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create();

        // throttle:6,1 — the first six requests go through, the seventh is 429.
        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($user)->post(route('verification.send'))->assertRedirect();
        }

        $this->actingAs($user)->post(route('verification.send'))->assertTooManyRequests();
    }

    public function test_unverified_user_is_redirected_to_notice(): void
    {
        $user = User::factory()->unverified()->create();

        // Temporary app-like route protected by `auth` + `verified` (AC AUTH-01.3);
        // the real app group is created in T12.
        Route::middleware(['auth', 'verified'])
            ->get('/_testing-verified', fn () => 'app');

        $this->actingAs($user)
            ->get('/_testing-verified')
            ->assertRedirect(route('verification.notice'));
    }
}
