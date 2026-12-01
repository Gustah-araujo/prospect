<?php

declare(strict_types=1);

namespace Tests\Feature\Testing;

use App\Models\User;
use App\Services\AgentConfigService;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Testing-only routes (T4): `/testing/*` exists while
 * `testing_routes.enabled` is on (phpunit.xml sets TESTING_ROUTES=true) and
 * answers 404 once the flag is off — never available in production.
 *
 * These routes are the test-side unlock for the CONF-03 read-only gate:
 * they complete the agent config without the onboarding chat and seed
 * database notifications for the Cypress `seedNotifications`/`clearNotifications`
 * commands.
 */
class TestingRoutesTest extends TestCase
{
    public function test_agent_config_route_completes_the_current_users_pending_config(): void
    {
        $user = User::factory()->create();

        $this->assertFalse(AgentConfigService::isComplete($user));

        $this->actingAs($user)
            ->post(route('testing.agent-config'))
            ->assertOk()
            ->assertJson(['completed' => true]);

        $this->assertTrue(AgentConfigService::isComplete($user));
        $this->assertDatabaseHas('agent_configs', [
            'user_id' => $user->id,
            'service_description' => 'Serviço de teste',
            'niches' => 'Nichos de teste',
            'tone_summary' => 'Tom de teste',
        ]);
    }

    public function test_testing_routes_answer_404_when_the_gate_is_disabled(): void
    {
        config(['testing_routes.enabled' => false]);

        $user = User::factory()->create();

        $this->actingAs($user)->post(route('testing.agent-config'))->assertNotFound();
        $this->actingAs($user)->post(route('testing.notifications'))->assertNotFound();
    }

    public function test_notifications_route_creates_unread_notifications_for_the_current_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)
            ->post(route('testing.notifications'), ['count' => 5, 'title' => 'Lead qualificado'])
            ->assertOk();

        $this->assertSame(5, $user->unreadNotifications()->count());
        $this->assertSame(0, $other->unreadNotifications()->count());

        $notification = $user->unreadNotifications()->first();
        $this->assertSame('Lead qualificado', $notification?->data['title']);

        // The CONF-02 shared badge count picks the seeded rows up.
        $this->get(route('contacts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('unread_notifications_count', 5));
    }

    public function test_clear_notifications_route_deletes_all_of_the_users_notifications(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('testing.notifications'), ['count' => 3]);
        $this->assertSame(3, $user->unreadNotifications()->count());

        $this->actingAs($user)
            ->delete(route('testing.notifications.clear'))
            ->assertOk()
            ->assertJson(['cleared' => true]);

        $this->assertSame(0, $user->unreadNotifications()->count());
        $this->assertDatabaseCount('notifications', 0);
    }
}
