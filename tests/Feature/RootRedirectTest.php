<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AgentConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Root redirect (TD8): `/` sends each visitor state to its target —
 * guest → login, authenticated unverified → verification notice,
 * authenticated verified → funnel. T8 (ONB-01.1) adds the pending-config
 * branch: authenticated verified without a complete agent config →
 * the onboarding chat.
 */
class RootRedirectTest extends TestCase
{
    use RefreshDatabase;

    /**
     * User whose agent config is complete — the root dispatch only
     * targets the funnel for complete users (T8, ONB-01.1).
     */
    private function userWithCompletedConfig(): User
    {
        $user = User::factory()->create();

        AgentConfig::factory()->completed()->forUser($user)->create();

        return $user;
    }

    public function test_guest_is_redirected_to_the_login_page(): void
    {
        $this->get(route('home'))
            ->assertRedirect(route('login'));
    }

    public function test_verified_user_is_redirected_to_the_funnel(): void
    {
        $user = $this->userWithCompletedConfig();

        $this->actingAs($user)
            ->get(route('home'))
            ->assertRedirect(route('funnel.index'));
    }

    public function test_verified_user_with_pending_config_is_redirected_to_the_onboarding(): void
    {
        $user = User::factory()->create();

        // ONB-01.1: the chat opens on the root landing for pending
        // users — only the dispatch decision, navigation stays free.
        $this->actingAs($user)
            ->get(route('home'))
            ->assertRedirect(route('onboarding.show'));
    }

    public function test_unverified_user_is_redirected_to_the_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get(route('home'))
            ->assertRedirect(route('verification.notice'));
    }
}
