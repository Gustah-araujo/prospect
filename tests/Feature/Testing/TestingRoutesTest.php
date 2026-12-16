<?php

declare(strict_types=1);

namespace Tests\Feature\Testing;

use App\Jobs\ProcessWhatsappTurnJob;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappNumber;
use App\Services\AgentConfigService;
use App\Services\EvolutionClient;
use Illuminate\Support\Facades\Queue;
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
        $this->actingAs($user)->post(route('testing.whatsapp-connect-number'))->assertNotFound();
        $this->actingAs($user)->post(route('testing.whatsapp-webhook'))->assertNotFound();
        $this->actingAs($user)->get(route('testing.whatsapp-sent'))->assertNotFound();
        $this->actingAs($user)->post(route('testing.leads.store'), ['name' => 'X', 'phone' => '1'])->assertNotFound();
    }

    public function test_leads_route_creates_a_qualified_lead_for_the_current_user(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)
            ->post(route('testing.leads.store'), [
                'name' => 'Lead de teste',
                'phone' => '5511988887777',
            ])
            ->assertOk()
            ->assertJson(['title' => 'Lead de teste']);

        $this->assertDatabaseHas('contacts', [
            'user_id' => $user->id,
            'name' => 'Lead de teste',
            'phone' => '5511988887777',
        ]);

        $this->assertDatabaseHas('opportunities', [
            'user_id' => $user->id,
            'title' => 'Lead de teste',
            'stage' => 'new',
            'lead_status' => 'qualificado',
        ]);

        $this->assertSame(0, $other->opportunities()->count());
    }

    public function test_connect_number_route_creates_and_then_reuses_a_connected_number(): void
    {
        $user = User::factory()->create();

        $this->assertSame(0, $user->whatsappNumbers()->count());

        $first = $this->actingAs($user)
            ->post(route('testing.whatsapp-connect-number'))
            ->assertOk()
            ->assertJson(['number' => '5511999999999'])
            ->json();

        $this->assertArrayHasKey('instance', $first);
        $this->assertSame(1, $user->whatsappNumbers()->count());

        $number = $user->whatsappNumbers()->sole();
        $this->assertSame('WhatsApp de teste', $number->label);
        $this->assertSame('connected', $number->status->value);
        $this->assertSame($first['instance'], $number->instance_name);

        // The second call reuses the existing connected number.
        $second = $this->actingAs($user)
            ->post(route('testing.whatsapp-connect-number'))
            ->assertOk()
            ->json();

        $this->assertSame($first['instance'], $second['instance']);
        $this->assertSame(1, $user->whatsappNumbers()->count());
    }

    public function test_webhook_route_persists_the_inbound_message_and_dispatches_the_turn(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $number = WhatsappNumber::factory()->forUser($user)->connected()->create([
            'instance_name' => 'prospect-testing-injection',
        ]);
        $lead = Opportunity::factory()
            ->forContact(Contact::factory()->for($user)->create(['phone' => '5511988887777']))
            ->create();
        $conversation = WhatsappConversation::factory()->forOpportunity($lead)->create([
            'whatsapp_number_id' => $number->id,
            'target_jid' => '5511988887777',
        ]);

        $this->actingAs($user)
            ->post(route('testing.whatsapp-webhook'), [
                'instance' => 'prospect-testing-injection',
                'remote_jid' => '5511988887777@s.whatsapp.net',
                'text' => 'Tenho interesse!',
                'message_key' => '3EB0TESTING1',
            ])
            ->assertOk()
            ->assertJson(['status' => 'ok']);

        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_conversation_id' => $conversation->id,
            'message_key' => '3EB0TESTING1',
            'from_me' => 0,
            'body' => 'Tenho interesse!',
        ]);

        Queue::assertPushed(
            ProcessWhatsappTurnJob::class,
            fn (ProcessWhatsappTurnJob $job): bool => $job->conversation->is($conversation),
        );
    }

    public function test_sent_route_returns_the_messages_recorded_by_the_evolution_fake(): void
    {
        config(['services.evolution.fake' => true]);
        EvolutionClient::fakeReset();

        $user = User::factory()->create();

        app(EvolutionClient::class)->sendText('prospect-testing', '5511999999999', 'Olá, teste!');

        $response = $this->actingAs($user)
            ->get(route('testing.whatsapp-sent'))
            ->assertOk();

        $this->assertSame('5511999999999', $response->json('messages.0.number'));
        $this->assertSame('Olá, teste!', $response->json('messages.0.text'));
        $this->assertSame(EvolutionClient::fakeSentMessages(), $response->json('messages'));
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
