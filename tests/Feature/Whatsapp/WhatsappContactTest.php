<?php

declare(strict_types=1);

namespace Tests\Feature\Whatsapp;

use App\Ai\Agents\ScriptedWhatsappAgent;
use App\Ai\Tools\SendWhatsappMessage;
use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use App\Enums\WhatsappConversationStatus;
use App\Jobs\SendWhatsappMessageJob;
use App\Jobs\StartWhatsappContactJob;
use App\Models\AgentConfig;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappNumber;
use App\Services\EvolutionClient;
use App\Services\WhatsappConversationService;
use App\Services\WhatsappSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\ObjectSchema;
use Laravel\Ai\Tools\Request;
use Tests\TestCase;

/**
 * T3 + T4 vertical slice: the "Contactar" action creates a queued
 * conversation, dispatches StartWhatsappContactJob after the transaction
 * commit, and the job runs the conversation agent (scripted fake in tests),
 * which sends the opening message through the Evolution fake and moves the
 * conversation to active. Every rejection path answers with the pt-BR
 * ValidationException message as a toast.
 */
class WhatsappContactTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Deterministic Evolution: no HTTP, in-memory fake.
        config(['services.evolution.fake' => true]);
        EvolutionClient::fakeReset();
    }

    /**
     * User whose agent config is complete — required by the `agent.config`
     * read-only gate on the contact route (CONF-03).
     */
    private function userWithCompletedConfig(): User
    {
        $user = User::factory()->create();

        AgentConfig::factory()->completed()->forUser($user)->create();

        return $user;
    }

    /**
     * A qualified lead (the only cycle status the contact action accepts),
     * attached to a contact of the given owner.
     */
    private function qualifiedLead(User $user, ?string $phone = '5511988887777'): Opportunity
    {
        $contact = Contact::factory()->for($user)->create(['phone' => $phone]);

        return Opportunity::factory()->forContact($contact)->create([
            'stage' => OpportunityStage::New,
            'lead_status' => LeadCycleStatus::Qualified,
            'position' => 0,
        ]);
    }

    /**
     * The connected WhatsApp number the contact service requires.
     */
    private function connectNumber(User $user): WhatsappNumber
    {
        return WhatsappNumber::factory()->forUser($user)->connected()->create();
    }

    public function test_contact_creates_a_queued_conversation_and_dispatches_the_job(): void
    {
        Queue::fake();

        $user = $this->userWithCompletedConfig();
        $this->connectNumber($user);
        $lead = $this->qualifiedLead($user);

        $response = $this->actingAs($user)
            ->post(route('opportunities.whatsapp-contact', $lead));

        $response->assertRedirect(route('funnel.index'))
            ->assertSessionHas('success', 'Contato iniciado! O agente vai entrar em contato pelo WhatsApp.');

        $conversation = WhatsappConversation::query()
            ->where('opportunity_id', $lead->id)
            ->sole();

        $this->assertSame(WhatsappConversationStatus::Queued, $conversation->status);
        $this->assertSame('5511988887777', $conversation->target_jid);
        $this->assertSame($user->id, $conversation->user_id);

        Queue::assertPushed(
            StartWhatsappContactJob::class,
            fn (StartWhatsappContactJob $job): bool => $job->conversation->is($conversation),
        );
    }

    public function test_contact_applies_the_configured_phone_override(): void
    {
        Queue::fake();
        config(['whatsapp.phone_override' => '5511900001111']);

        $user = $this->userWithCompletedConfig();
        $this->connectNumber($user);
        $lead = $this->qualifiedLead($user, '5511988887777');

        $this->actingAs($user)
            ->post(route('opportunities.whatsapp-contact', $lead))
            ->assertRedirect(route('funnel.index'));

        $conversation = WhatsappConversation::query()
            ->where('opportunity_id', $lead->id)
            ->sole();

        $this->assertSame('5511900001111', $conversation->target_jid);
    }

    public function test_the_contact_job_runs_the_opening_turn_inline(): void
    {
        // QUEUE_CONNECTION=sync: the dispatched job runs before the response.
        config(['whatsapp.fake' => true]);

        $user = $this->userWithCompletedConfig();
        $this->connectNumber($user);
        $lead = $this->qualifiedLead($user);

        $this->actingAs($user)
            ->post(route('opportunities.whatsapp-contact', $lead))
            ->assertRedirect(route('funnel.index'));

        $conversation = WhatsappConversation::query()
            ->where('opportunity_id', $lead->id)
            ->sole();

        $this->assertSame(WhatsappConversationStatus::Active, $conversation->status);
        $this->assertTrue($conversation->messages()->where('from_me', true)->exists());
    }

    public function test_contact_rejects_a_lead_that_is_not_qualified(): void
    {
        Queue::fake();

        $user = $this->userWithCompletedConfig();
        $this->connectNumber($user);

        $contact = Contact::factory()->for($user)->create(['phone' => '5511988887777']);
        $lead = Opportunity::factory()->forContact($contact)->create([
            'stage' => OpportunityStage::New,
            'lead_status' => LeadCycleStatus::Enriched,
            'position' => 0,
        ]);

        $this->actingAs($user)
            ->post(route('opportunities.whatsapp-contact', $lead))
            ->assertRedirect(route('funnel.index'))
            ->assertSessionHas('error', 'Somente leads qualificados podem ser contactados.');

        $this->assertDatabaseCount('whatsapp_conversations', 0);
        Queue::assertNotPushed(StartWhatsappContactJob::class);
    }

    public function test_contact_rejects_a_terminal_opportunity(): void
    {
        Queue::fake();

        $user = $this->userWithCompletedConfig();
        $this->connectNumber($user);
        $lead = $this->qualifiedLead($user);
        $lead->forceFill(['stage' => OpportunityStage::Won])->save();

        $this->actingAs($user)
            ->post(route('opportunities.whatsapp-contact', $lead))
            ->assertRedirect(route('funnel.index'))
            ->assertSessionHas('error', 'Leads com oportunidade fechada não podem ser contactados.');

        $this->assertDatabaseCount('whatsapp_conversations', 0);
    }

    public function test_contact_rejects_a_lead_without_a_phone_and_without_override(): void
    {
        Queue::fake();
        config(['whatsapp.phone_override' => null]);

        $user = $this->userWithCompletedConfig();
        $this->connectNumber($user);
        $lead = $this->qualifiedLead($user, null);

        $this->actingAs($user)
            ->post(route('opportunities.whatsapp-contact', $lead))
            ->assertRedirect(route('funnel.index'))
            ->assertSessionHas('error', 'O contato não tem telefone para WhatsApp.');

        $this->assertDatabaseCount('whatsapp_conversations', 0);
    }

    public function test_contact_rejects_when_the_user_has_no_connected_number(): void
    {
        Queue::fake();

        $user = $this->userWithCompletedConfig();
        // A pending number is not enough: the contact needs a connected one.
        WhatsappNumber::factory()->forUser($user)->create();
        $lead = $this->qualifiedLead($user);

        $this->actingAs($user)
            ->post(route('opportunities.whatsapp-contact', $lead))
            ->assertRedirect(route('funnel.index'))
            ->assertSessionHas('error', 'Conecte um número no WhatsApp nas Configurações.');

        $this->assertDatabaseCount('whatsapp_conversations', 0);
    }

    public function test_contact_rejects_when_the_lead_already_has_an_active_conversation(): void
    {
        Queue::fake();

        foreach ([WhatsappConversationStatus::Queued, WhatsappConversationStatus::Active] as $status) {
            $user = $this->userWithCompletedConfig();
            $this->connectNumber($user);
            $lead = $this->qualifiedLead($user);

            WhatsappConversation::factory()
                ->forOpportunity($lead)
                ->create(['status' => $status]);

            $this->actingAs($user)
                ->post(route('opportunities.whatsapp-contact', $lead))
                ->assertRedirect(route('funnel.index'))
                ->assertSessionHas('error', 'Este lead já está em conversa.');
        }
    }

    public function test_contact_returns_404_for_another_users_lead(): void
    {
        Queue::fake();

        $user = $this->userWithCompletedConfig();
        $this->connectNumber($user);
        $foreignLead = $this->qualifiedLead(User::factory()->create());

        $this->actingAs($user)
            ->post(route('opportunities.whatsapp-contact', $foreignLead))
            ->assertNotFound();

        $this->assertDatabaseCount('whatsapp_conversations', 0);
        Queue::assertNotPushed(StartWhatsappContactJob::class);
    }

    public function test_contact_is_forbidden_without_a_completed_agent_config(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $this->connectNumber($user);
        $lead = $this->qualifiedLead($user);

        $this->actingAs($user)
            ->post(route('opportunities.whatsapp-contact', $lead))
            ->assertForbidden();

        $this->assertDatabaseCount('whatsapp_conversations', 0);
        Queue::assertNotPushed(StartWhatsappContactJob::class);
    }

    public function test_sender_queues_the_outbound_message_and_the_delivery_job_sends_it(): void
    {
        config([
            'whatsapp.typing_min_seconds' => 2,
            'whatsapp.typing_max_seconds' => 2,
        ]);

        $target = '5511988887777';

        $user = User::factory()->create();
        $lead = $this->qualifiedLead($user);
        $conversation = WhatsappConversation::factory()->forOpportunity($lead)->create([
            'status' => WhatsappConversationStatus::Queued,
            'target_jid' => $target,
        ]);

        Queue::fake();

        $message = app(WhatsappSender::class)->queue($conversation, 'Olá, tudo bem?');

        $this->assertTrue($message->from_me);
        $this->assertSame('Olá, tudo bem?', $message->body);
        $this->assertSame('queued', $message->status);
        $this->assertNotNull($message->message_timestamp);
        $this->assertSame($target, $conversation->refresh()->target_jid);

        Queue::assertPushed(
            SendWhatsappMessageJob::class,
            fn (SendWhatsappMessageJob $job): bool => $job->message->is($message),
        );

        (new SendWhatsappMessageJob($message))->handle(app(WhatsappSender::class));

        $message->refresh();

        $this->assertSame('sent', $message->status);

        $sent = EvolutionClient::fakeSentMessages();

        $this->assertSame($target, $sent[0]['number']);
        $this->assertSame('Olá, tudo bem?', $sent[0]['text']);
        $this->assertSame($conversation->whatsappNumber->instance_name, $sent[0]['instance']);
        // The typing delay is within the configured 2s window (±20% jitter).
        $this->assertGreaterThanOrEqual(1600, $sent[0]['delay']);
        $this->assertLessThanOrEqual(2400, $sent[0]['delay']);
    }

    public function test_sender_applies_the_phone_override_and_persists_the_new_target_jid(): void
    {
        config(['whatsapp.phone_override' => '5511900001111']);

        $user = User::factory()->create();
        $lead = $this->qualifiedLead($user);
        $conversation = WhatsappConversation::factory()->forOpportunity($lead)->create([
            'status' => WhatsappConversationStatus::Queued,
            'target_jid' => '5511988887777',
        ]);

        $message = app(WhatsappSender::class)->queue($conversation, 'Olá!');

        (new SendWhatsappMessageJob($message))->handle(app(WhatsappSender::class));

        $this->assertSame('5511900001111', $conversation->refresh()->target_jid);
        $this->assertSame('5511900001111', EvolutionClient::fakeSentMessages()[0]['number']);
    }

    public function test_sender_posts_the_typing_delay_to_the_evolution_api(): void
    {
        config([
            'services.evolution.fake' => false,
            'services.evolution.base_url' => 'http://evolution.test',
            'services.evolution.resolve_url' => null,
            'whatsapp.typing_min_seconds' => 2,
            'whatsapp.typing_max_seconds' => 2,
        ]);

        Http::fake([
            'http://evolution.test/message/sendText/*' => Http::response([
                'key' => ['id' => '3EB0C1B0A1B2C3D4E5F6A7B8'],
                'status' => 'sent',
            ], 200),
        ]);

        $user = User::factory()->create();
        $lead = $this->qualifiedLead($user);
        $conversation = WhatsappConversation::factory()->forOpportunity($lead)->create([
            'target_jid' => '5511988887777',
        ]);

        Queue::fake();

        $message = app(WhatsappSender::class)->queue($conversation, 'Olá!');

        app(WhatsappSender::class)->deliver($message);

        Http::assertSent(function (ClientRequest $request): bool {
            if (! str_starts_with($request->url(), 'http://evolution.test/message/sendText/')) {
                return false;
            }

            $data = $request->data();

            return $data['number'] === '5511988887777'
                && $data['text'] === 'Olá!'
                && $data['delay'] >= 1600
                && $data['delay'] <= 2400;
        });
    }

    public function test_start_sends_the_scripted_opening_and_moves_the_conversation_to_active(): void
    {
        config(['whatsapp.fake' => true]);

        Queue::fake();

        $user = User::factory()->create();
        $lead = $this->qualifiedLead($user);
        $conversation = WhatsappConversation::factory()->forOpportunity($lead)->create([
            'status' => WhatsappConversationStatus::Queued,
            'target_jid' => '5511988887777',
        ]);

        app(WhatsappConversationService::class)->start($conversation);

        $conversation->refresh();

        $this->assertSame(WhatsappConversationStatus::Active, $conversation->status);
        $this->assertNotNull($conversation->started_at);

        $outbound = $conversation->messages()->where('from_me', true)->sole();

        // The opening is queued (async); the delivery job sends it later.
        $this->assertSame(ScriptedWhatsappAgent::OPENING_MESSAGE, $outbound->body);
        $this->assertSame('queued', $outbound->status);
        $this->assertSame([], EvolutionClient::fakeSentMessages());

        (new SendWhatsappMessageJob($outbound))->handle(app(WhatsappSender::class));

        $this->assertSame('sent', $outbound->refresh()->status);
        $this->assertSame('5511988887777', EvolutionClient::fakeSentMessages()[0]['number']);
    }

    public function test_start_does_nothing_when_the_conversation_is_no_longer_queued(): void
    {
        config(['whatsapp.fake' => true]);

        $user = User::factory()->create();
        $lead = $this->qualifiedLead($user);
        $conversation = WhatsappConversation::factory()->forOpportunity($lead)->create([
            'status' => WhatsappConversationStatus::Active,
        ]);

        app(WhatsappConversationService::class)->start($conversation);

        $this->assertSame(WhatsappConversationStatus::Active, $conversation->refresh()->status);
        $this->assertNull($conversation->started_at);
        $this->assertSame([], EvolutionClient::fakeSentMessages());
    }

    public function test_delivery_job_marks_the_message_failed_when_the_evolution_send_fails(): void
    {
        config([
            'services.evolution.fake' => false,
            'services.evolution.base_url' => 'http://evolution.test',
            'services.evolution.resolve_url' => null,
        ]);

        Http::fake([
            'http://evolution.test/*' => Http::response(['message' => 'Evolution indisponível'], 503),
        ]);

        Queue::fake();

        $user = User::factory()->create();
        $lead = $this->qualifiedLead($user);
        $conversation = WhatsappConversation::factory()->forOpportunity($lead)->create();

        $message = app(WhatsappSender::class)->queue($conversation, 'Olá!');

        (new SendWhatsappMessageJob($message))->handle(app(WhatsappSender::class));

        $this->assertSame('failed', $message->refresh()->status);
        // The conversation is untouched: the next inbound message can retry.
        $this->assertSame(WhatsappConversationStatus::Active, $conversation->refresh()->status);
    }

    public function test_send_tool_allows_a_single_message_per_turn(): void
    {
        $user = User::factory()->create();
        $lead = $this->qualifiedLead($user);
        $conversation = WhatsappConversation::factory()->forOpportunity($lead)->create();

        $tool = new SendWhatsappMessage($conversation);

        $confirmation = (string) $tool->handle(new Request(['text' => 'Olá, tudo bem?']));

        $this->assertStringContainsString('Mensagem enfileirada', $confirmation);
        $this->assertSame(1, $conversation->messages()->where('from_me', true)->count());

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Você já enviou uma mensagem neste turno. Envie no máximo uma por turno.');

        $tool->handle(new Request(['text' => 'Outra mensagem']));
    }

    public function test_send_tool_requires_a_text(): void
    {
        $user = User::factory()->create();
        $lead = $this->qualifiedLead($user);
        $conversation = WhatsappConversation::factory()->forOpportunity($lead)->create();

        $this->expectException(ValidationException::class);

        (new SendWhatsappMessage($conversation))->handle(new Request(['text' => '']));
    }

    public function test_send_tool_exposes_an_llm_ready_schema(): void
    {
        $user = User::factory()->create();
        $lead = $this->qualifiedLead($user);
        $conversation = WhatsappConversation::factory()->forOpportunity($lead)->create();

        $schema = (new ObjectSchema((new SendWhatsappMessage($conversation))->schema(new JsonSchemaTypeFactory)))->toSchema();

        $this->assertSame('object', $schema['type']);
        $this->assertSame(['text'], array_keys($schema['properties']));
        $this->assertSame(['text'], $schema['required']);
        $this->assertSame('string', $schema['properties']['text']['type']);
        $this->assertNotSame('', trim((string) $schema['properties']['text']['description']));
    }
}
