<?php

declare(strict_types=1);

namespace Tests\Feature\Whatsapp;

use App\Ai\Agents\ScriptedWhatsappAgent;
use App\Ai\Tools\MarkInterested;
use App\Ai\Tools\MarkRejected;
use App\Ai\Tools\SendWhatsappMessage;
use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use App\Enums\WhatsappConversationStatus;
use App\Jobs\SendWhatsappMessageJob;
use App\Jobs\StartWhatsappContactJob;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Services\EvolutionClient;
use App\Services\WhatsappConversationService;
use App\Services\WhatsappSender;
use App\Services\WhatsappWebhookService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Mockery;
use RuntimeException;
use Tests\TestCase;

/**
 * Defensive paths of the WhatsApp slice: tool descriptions and the one-message
 * guard, the scripted agent surface, the webhook's ignore branches (missing
 * key/instance, group JID, unknown media) and the sender's fallbacks.
 */
class WhatsappEdgeCasesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.evolution.fake' => true,
            'whatsapp.fake' => true,
            'whatsapp.phone_override' => null,
            'whatsapp.webhook_token' => 'test-token',
        ]);

        EvolutionClient::fakeReset();
    }

    public function test_tool_descriptions_are_available(): void
    {
        $conversation = $this->conversation(WhatsappConversationStatus::Active);

        $this->assertNotSame('', (string) (new SendWhatsappMessage($conversation))->description());
        $this->assertNotSame('', (string) (new MarkInterested($conversation))->description());
        $this->assertNotSame('', (string) (new MarkRejected($conversation))->description());
    }

    public function test_send_whatsapp_message_rejects_a_second_call_in_the_same_turn(): void
    {
        $tool = new SendWhatsappMessage($this->conversation(WhatsappConversationStatus::Active));

        $tool->handle(new Request(['text' => 'Oi']));

        $this->expectException(ValidationException::class);

        $tool->handle(new Request(['text' => 'Segunda mensagem']));
    }

    public function test_scripted_agent_exposes_instructions_and_tools(): void
    {
        $agent = new ScriptedWhatsappAgent($this->conversation(WhatsappConversationStatus::Active));

        $this->assertStringContainsString('roteirizado', (string) $agent->instructions());
        $this->assertCount(1, $agent->tools());
    }

    public function test_webhook_ignores_payloads_without_a_key_or_instance(): void
    {
        $service = app(WhatsappWebhookService::class);

        $service->handle(['event' => 'messages.upsert', 'data' => []]);
        $service->handle([
            'event' => 'messages.upsert',
            'instance' => 'unknown-instance',
            'data' => ['key' => ['remoteJid' => '5511988887777@s.whatsapp.net', 'id' => 'k-1']],
        ]);

        $this->assertDatabaseCount('whatsapp_messages', 0);
    }

    public function test_webhook_ignores_group_jids(): void
    {
        $conversation = $this->conversation(WhatsappConversationStatus::Active);

        app(WhatsappWebhookService::class)->handle([
            'event' => 'messages.upsert',
            'instance' => $conversation->whatsappNumber->instance_name,
            'data' => ['key' => [
                'remoteJid' => '12345@g.us',
                'fromMe' => false,
                'id' => 'group-1',
            ]],
        ]);

        $this->assertDatabaseCount('whatsapp_messages', 0);
    }

    public function test_webhook_stores_a_media_marker(): void
    {
        $conversation = $this->conversation(WhatsappConversationStatus::Active);

        app(WhatsappWebhookService::class)->handle($this->payload(
            $conversation,
            ['imageMessage' => ['caption' => 'oi']],
            'media-1',
        ));

        $this->assertDatabaseHas('whatsapp_messages', [
            'message_key' => 'media-1',
            'media_type' => 'image',
            'body' => '<imagem>',
        ]);
    }

    public function test_webhook_stores_an_empty_body_when_the_message_has_no_known_field(): void
    {
        $conversation = $this->conversation(WhatsappConversationStatus::Active);

        app(WhatsappWebhookService::class)->handle(
            $this->payload($conversation, ['reactionMessage' => []], 'empty-1'),
        );

        $this->assertDatabaseHas('whatsapp_messages', ['message_key' => 'empty-1', 'body' => '']);
    }

    public function test_sender_applies_the_configured_typing_window(): void
    {
        config([
            'whatsapp.typing_min_seconds' => 3,
            'whatsapp.typing_max_seconds' => 3,
        ]);

        Queue::fake();

        $message = app(WhatsappSender::class)->queue(
            $this->conversation(WhatsappConversationStatus::Active),
            'Oi',
        );

        (new SendWhatsappMessageJob($message))->handle(app(WhatsappSender::class));

        $sent = EvolutionClient::fakeSentMessages();

        $this->assertGreaterThanOrEqual(2400, $sent[0]['delay']);
        $this->assertLessThanOrEqual(3600, $sent[0]['delay']);
    }

    public function test_sender_falls_back_to_a_generated_key_when_the_api_omits_it(): void
    {
        $client = Mockery::mock(EvolutionClient::class);
        $client->shouldReceive('sendText')->once()->andReturn([]);

        $this->app->instance(EvolutionClient::class, $client);

        Queue::fake();

        $message = app(WhatsappSender::class)->queue(
            $this->conversation(WhatsappConversationStatus::Active),
            'Oi',
        );

        app(WhatsappSender::class)->deliver($message);

        $this->assertStringStartsWith('outbound-', $message->refresh()->message_key);
    }

    public function test_contact_job_marks_the_conversation_failed_when_the_service_throws(): void
    {
        $conversation = $this->conversation(WhatsappConversationStatus::Queued);

        $this->mock(WhatsappConversationService::class, function ($mock): void {
            $mock->shouldReceive('start')->andThrow(new RuntimeException('boom'));
        });

        (new StartWhatsappContactJob($conversation))
            ->handle(app(WhatsappConversationService::class));

        $this->assertSame(WhatsappConversationStatus::Failed, $conversation->refresh()->status);
    }

    public function test_webhook_ignores_a_payload_without_a_message_key(): void
    {
        $conversation = $this->conversation(WhatsappConversationStatus::Active);

        app(WhatsappWebhookService::class)->handle([
            'event' => 'messages.upsert',
            'instance' => $conversation->whatsappNumber->instance_name,
            'data' => ['key' => [
                'remoteJid' => $conversation->target_jid.'@s.whatsapp.net',
                'fromMe' => false,
            ]],
        ]);

        $this->assertDatabaseCount('whatsapp_messages', 0);
    }

    public function test_webhook_ignores_an_empty_instance_or_a_jid_without_digits(): void
    {
        $conversation = $this->conversation(WhatsappConversationStatus::Active);
        $service = app(WhatsappWebhookService::class);

        $service->handle([
            'event' => 'messages.upsert',
            'instance' => '',
            'data' => ['key' => ['remoteJid' => '5511988887777@s.whatsapp.net', 'id' => 'k-2']],
        ]);
        $service->handle([
            'event' => 'messages.upsert',
            'instance' => $conversation->whatsappNumber->instance_name,
            'data' => ['key' => ['remoteJid' => 'abc@s.whatsapp.net', 'fromMe' => false, 'id' => 'k-3']],
        ]);

        $this->assertDatabaseCount('whatsapp_messages', 0);
    }

    public function test_conversation_service_ignores_a_conversation_that_is_not_queued_or_active(): void
    {
        $service = app(WhatsappConversationService::class);
        $rejected = $this->conversation(WhatsappConversationStatus::Rejected);

        $service->start($rejected);
        $service->runTurn($rejected);

        $this->assertSame(WhatsappConversationStatus::Rejected, $rejected->refresh()->status);
    }

    public function test_run_turn_does_nothing_when_there_is_no_inbound_message(): void
    {
        $conversation = $this->conversation(WhatsappConversationStatus::Active);

        app(WhatsappConversationService::class)->runTurn($conversation);

        $this->assertSame(0, $conversation->refresh()->turn_count);
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private function payload(WhatsappConversation $conversation, array $message, string $key): array
    {
        return [
            'event' => 'messages.upsert',
            'instance' => $conversation->whatsappNumber->instance_name,
            'data' => [
                'key' => [
                    'remoteJid' => $conversation->target_jid.'@s.whatsapp.net',
                    'fromMe' => false,
                    'id' => $key,
                ],
                'message' => $message,
                'messageTimestamp' => now()->timestamp,
            ],
        ];
    }

    private function conversation(WhatsappConversationStatus $status): WhatsappConversation
    {
        $user = User::factory()->create();

        $lead = Opportunity::factory()
            ->forContact(Contact::factory()->for($user)->create([
                'name' => 'Vera Vale',
                'phone' => '5511988887777',
            ]))
            ->create([
                'stage' => OpportunityStage::New,
                'lead_status' => LeadCycleStatus::Qualified,
            ]);

        return WhatsappConversation::factory()
            ->forOpportunity($lead)
            ->create(['status' => $status]);
    }
}
