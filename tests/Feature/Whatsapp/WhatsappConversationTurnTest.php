<?php

declare(strict_types=1);

namespace Tests\Feature\Whatsapp;

use App\Ai\Agents\ScriptedWhatsappAgent;
use App\Ai\Tools\MarkInterested;
use App\Ai\Tools\MarkRejected;
use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use App\Enums\WhatsappConversationStatus;
use App\Jobs\ProcessWhatsappTurnJob;
use App\Jobs\SendWhatsappMessageJob;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Notifications\LeadMarkedPotential;
use App\Services\EvolutionClient;
use App\Services\LeadCycleService;
use App\Services\WhatsappConversationService;
use App\Services\WhatsappSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\ObjectSchema;
use Laravel\Ai\Tools\Request;
use RuntimeException;
use Tests\TestCase;
use Throwable;

/**
 * WA-04/05/06: one inbound message becomes one queued agent turn. The turn is
 * locked by `pending_since`, runs the scripted agent (deterministic in tests),
 * counts itself, and clears the lock on success and on failure. The agent can
 * keep the conversation active (reply), escalate it as Potencial or reject it
 * as lost — each decision also moving the lead cycle.
 */
class WhatsappConversationTurnTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.evolution.fake' => true,
            'whatsapp.fake' => true,
            'whatsapp.phone_override' => null,
        ]);

        EvolutionClient::fakeReset();
    }

    /**
     * An active conversation over a qualified lead (the only state the turn
     * service accepts).
     */
    private function activeConversation(): WhatsappConversation
    {
        $user = User::factory()->create();
        $lead = Opportunity::factory()
            ->forContact(Contact::factory()->for($user)->create(['phone' => '5511988887777']))
            ->create([
                'stage' => OpportunityStage::New,
                'lead_status' => LeadCycleStatus::Qualified,
                'position' => 0,
            ]);

        return WhatsappConversation::factory()->forOpportunity($lead)->create([
            'status' => WhatsappConversationStatus::Active,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function inbound(WhatsappConversation $conversation, string $body, array $overrides = []): void
    {
        $conversation->messages()->create(array_merge([
            'message_key' => '3EB0INBOUND'.((string) count($conversation->messages()->get())),
            'from_me' => false,
            'body' => $body,
            'message_timestamp' => now(),
        ], $overrides));
    }

    public function test_run_turn_replies_with_the_scripted_agent_and_counts_the_turn(): void
    {
        $conversation = $this->activeConversation();
        $this->inbound($conversation, 'Como funciona o serviço?');

        app(WhatsappConversationService::class)->runTurn($conversation);

        $conversation->refresh();

        $this->assertSame(WhatsappConversationStatus::Active, $conversation->status);
        $this->assertSame(1, $conversation->turn_count);
        $this->assertSame('Resposta enviada ao lead.', $conversation->summary);

        $outbound = $conversation->messages()->where('from_me', true)->sole();

        $this->assertSame(ScriptedWhatsappAgent::REPLY_MESSAGE, $outbound->body);
        $this->assertSame('sent', $outbound->status);
    }

    public function test_run_turn_escalates_on_interest(): void
    {
        $conversation = $this->activeConversation();
        $this->inbound($conversation, 'Tenho interesse, quero saber mais.');

        app(WhatsappConversationService::class)->runTurn($conversation);

        $conversation->refresh();

        $this->assertSame(WhatsappConversationStatus::Escalated, $conversation->status);
        $this->assertSame(1, $conversation->turn_count);
        $this->assertNotNull($conversation->decision_reason);
        $this->assertNotNull($conversation->decided_at);
        $this->assertNotNull($conversation->finished_at);

        $this->assertTrue($conversation->opportunity->refresh()->is_potential);

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $conversation->user_id,
            'type' => LeadMarkedPotential::class,
        ]);
    }

    public function test_run_turn_rejects_on_disinterest(): void
    {
        $conversation = $this->activeConversation();
        $this->inbound($conversation, 'Não tenho interesse, obrigado.');

        app(WhatsappConversationService::class)->runTurn($conversation);

        $conversation->refresh();

        $this->assertSame(WhatsappConversationStatus::Rejected, $conversation->status);
        $this->assertSame(1, $conversation->turn_count);
        $this->assertNotNull($conversation->decision_reason);
        $this->assertNotNull($conversation->decided_at);
        $this->assertNotNull($conversation->finished_at);

        $lead = $conversation->opportunity->refresh();

        $this->assertSame(OpportunityStage::Lost, $lead->stage);
        $this->assertSame(LeadCycleStatus::Rejected, $lead->lead_status);
        $this->assertNotNull($lead->closed_at);
        $this->assertNotNull($lead->lead_reason);
    }

    public function test_run_turn_releases_the_lock_on_success(): void
    {
        $conversation = $this->activeConversation();
        $this->inbound($conversation, 'Como funciona?');

        app(WhatsappConversationService::class)->runTurn($conversation);

        $this->assertNull($conversation->refresh()->pending_since);
    }

    public function test_run_turn_releases_the_lock_on_failure(): void
    {
        $conversation = $this->activeConversation();
        $conversation->forceFill(['target_jid' => ''])->save();
        $this->inbound($conversation, 'Como funciona?');

        try {
            app(WhatsappConversationService::class)->runTurn($conversation);

            $this->fail('Expected the turn to fail with an invalid destination.');
        } catch (Throwable) {
            // The sender rejects the invalid destination; the lock must still go.
        }

        $this->assertNull($conversation->refresh()->pending_since);
    }

    public function test_terminal_conversation_does_not_run_a_turn(): void
    {
        $conversation = $this->activeConversation();
        $conversation->forceFill(['status' => WhatsappConversationStatus::Rejected])->save();
        $this->inbound($conversation, 'Como funciona?');

        app(WhatsappConversationService::class)->runTurn($conversation);

        $conversation->refresh();

        $this->assertSame(0, $conversation->turn_count);
        $this->assertNull($conversation->pending_since);
        $this->assertSame([], EvolutionClient::fakeSentMessages());
    }

    public function test_reject_as_lost_forces_the_terminal_lead_state(): void
    {
        $conversation = $this->activeConversation();
        $lead = $conversation->opportunity;

        LeadCycleService::rejectAsLost($lead, 'Sem interesse no serviço.');

        $lead->refresh();

        $this->assertSame(OpportunityStage::Lost, $lead->stage);
        $this->assertSame(LeadCycleStatus::Rejected, $lead->lead_status);
        $this->assertNotNull($lead->closed_at);
        $this->assertSame('Sem interesse no serviço.', $lead->lead_reason);
    }

    public function test_escalate_flags_the_lead_potential_and_notifies(): void
    {
        $conversation = $this->activeConversation();

        app(WhatsappConversationService::class)->escalate(
            $conversation->opportunity,
            'O lead demonstrou interesse.',
        );

        $conversation->refresh();

        $this->assertSame(WhatsappConversationStatus::Escalated, $conversation->status);
        $this->assertSame('O lead demonstrou interesse.', $conversation->decision_reason);
        $this->assertNotNull($conversation->decided_at);
        $this->assertNotNull($conversation->finished_at);
        $this->assertTrue($conversation->opportunity->refresh()->is_potential);

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $conversation->user_id,
            'type' => LeadMarkedPotential::class,
        ]);
    }

    public function test_process_turn_job_runs_the_turn(): void
    {
        $conversation = $this->activeConversation();
        $this->inbound($conversation, 'Como funciona?');

        // QUEUE_CONNECTION=sync: the dispatched job runs before the assertion.
        ProcessWhatsappTurnJob::dispatch($conversation);

        $conversation->refresh();

        $this->assertSame(1, $conversation->turn_count);
        $this->assertTrue($conversation->messages()->where('from_me', true)->exists());
        $this->assertNull($conversation->pending_since);
    }

    public function test_process_turn_job_marks_the_conversation_failed_when_the_service_throws(): void
    {
        $this->mock(WhatsappConversationService::class, function ($mock): void {
            $mock->shouldReceive('runTurn')->andThrow(new RuntimeException('boom'));
        });

        $conversation = $this->activeConversation();
        $this->inbound($conversation, 'Oi');

        (new ProcessWhatsappTurnJob($conversation))
            ->handle(app(WhatsappConversationService::class));

        $conversation->refresh();

        $this->assertSame(WhatsappConversationStatus::Failed, $conversation->status);
        $this->assertNotNull($conversation->finished_at);
    }

    public function test_delivery_job_marks_the_message_failed_when_the_target_is_invalid(): void
    {
        Queue::fake();

        $conversation = $this->activeConversation();

        $message = app(WhatsappSender::class)->queue($conversation, 'Olá!');

        $conversation->forceFill(['target_jid' => ''])->save();

        (new SendWhatsappMessageJob($message))->handle(app(WhatsappSender::class));

        $this->assertSame('failed', $message->refresh()->status);
        $this->assertSame(WhatsappConversationStatus::Active, $conversation->refresh()->status);
    }

    public function test_mark_interested_tool_requires_a_reason(): void
    {
        $conversation = $this->activeConversation();

        $this->expectException(ValidationException::class);

        (new MarkInterested($conversation))->handle(new Request([]));
    }

    public function test_mark_rejected_tool_requires_a_reason(): void
    {
        $conversation = $this->activeConversation();

        $this->expectException(ValidationException::class);

        (new MarkRejected($conversation))->handle(new Request([]));
    }

    public function test_decision_tools_expose_llm_ready_schemas(): void
    {
        $conversation = $this->activeConversation();

        foreach ([new MarkInterested($conversation), new MarkRejected($conversation)] as $tool) {
            $schema = (new ObjectSchema($tool->schema(new JsonSchemaTypeFactory)))->toSchema();

            $this->assertSame('object', $schema['type']);
            $this->assertSame(['reason'], array_keys($schema['properties']));
            $this->assertSame(['reason'], $schema['required']);
            $this->assertSame('string', $schema['properties']['reason']['type']);
            $this->assertNotSame('', trim((string) $schema['properties']['reason']['description']));
        }
    }
}
