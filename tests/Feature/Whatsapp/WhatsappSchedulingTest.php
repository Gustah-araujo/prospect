<?php

declare(strict_types=1);

namespace Tests\Feature\Whatsapp;

use App\Ai\Agents\WhatsappConversationAgent;
use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use App\Enums\WhatsappConversationStatus;
use App\Enums\WhatsappScheduledMessageKind;
use App\Enums\WhatsappScheduledMessageStatus;
use App\Jobs\ProcessWhatsappScheduledMessageJob;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\OpportunityNote;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Services\EvolutionClient;
use App\Services\WhatsappConversationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Follow-up scheduling, referral contacts and the lead dossier: the agent can
 * pause a conversation for a later follow-up, schedule the first message to
 * another contact a referral pointed to, and keep a notes thread it reads back
 * as memory.
 */
class WhatsappSchedulingTest extends TestCase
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

    public function test_schedule_follow_up_pauses_the_conversation_and_dispatches_the_job(): void
    {
        Queue::fake();

        $conversation = $this->activeConversation();

        $scheduled = app(WhatsappConversationService::class)->scheduleFollowUp(
            $conversation,
            7,
            'Retomar o assunto em uma semana.',
        );

        $this->assertSame(WhatsappConversationStatus::WaitingFollowUp, $conversation->refresh()->status);
        $this->assertSame(WhatsappScheduledMessageKind::FollowUp, $scheduled->kind);
        $this->assertSame(WhatsappScheduledMessageStatus::Scheduled, $scheduled->status);
        $this->assertSame($conversation->id, $scheduled->whatsapp_conversation_id);
        $this->assertDatabaseHas('opportunity_notes', [
            'opportunity_id' => $conversation->opportunity_id,
            'author' => OpportunityNote::AUTHOR_AGENT,
            'body' => 'Retomar o assunto em uma semana.',
        ]);

        Queue::assertPushed(ProcessWhatsappScheduledMessageJob::class);
    }

    public function test_schedule_message_to_contact_creates_the_contact_and_a_new_conversation(): void
    {
        Queue::fake();

        $conversation = $this->activeConversation();
        $opportunity = $conversation->opportunity;

        $new = app(WhatsappConversationService::class)->scheduleMessageToContact(
            $conversation,
            'Chefe',
            '5511977776666',
            'A atendente passou o contato do responsável.',
        );

        $this->assertInstanceOf(WhatsappConversation::class, $new);
        $this->assertNotSame($conversation->id, $new->id);
        $this->assertSame($opportunity->id, $new->opportunity_id);
        $this->assertNotSame($conversation->contact_id, $new->contact_id);

        $this->assertDatabaseHas('contacts', ['user_id' => $opportunity->user_id, 'name' => 'Chefe']);
        $this->assertDatabaseHas('opportunity_contacts', [
            'opportunity_id' => $opportunity->id,
            'contact_id' => $new->contact_id,
            'role' => 'referral',
        ]);
        $this->assertDatabaseHas('whatsapp_scheduled_messages', [
            'whatsapp_conversation_id' => $new->id,
            'kind' => WhatsappScheduledMessageKind::NewContact->value,
        ]);

        Queue::assertPushed(ProcessWhatsappScheduledMessageJob::class);
    }

    public function test_record_note_appends_to_the_dossier(): void
    {
        $conversation = $this->activeConversation();

        $note = app(WhatsappConversationService::class)->recordNote($conversation, 'Lead pediu para voltar depois.');

        $this->assertSame(OpportunityNote::AUTHOR_AGENT, $note->author);
        $this->assertSame($conversation->opportunity_id, $note->opportunity_id);
        $this->assertDatabaseHas('opportunity_notes', ['id' => $note->id]);
    }

    public function test_the_scheduled_follow_up_job_runs_the_agent_turn(): void
    {
        $conversation = $this->activeConversation();

        $scheduled = app(WhatsappConversationService::class)->scheduleFollowUp($conversation, 1);

        (new ProcessWhatsappScheduledMessageJob($scheduled))
            ->handle(app(WhatsappConversationService::class));

        $this->assertSame(WhatsappScheduledMessageStatus::Sent, $scheduled->refresh()->status);
        $this->assertNotNull($scheduled->sent_at);
        // The follow-up turn sends a message and the conversation is active.
        $this->assertSame(WhatsappConversationStatus::Active, $conversation->refresh()->status);
        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_conversation_id' => $conversation->id,
            'from_me' => 1,
        ]);
    }

    public function test_the_agent_opening_is_a_permission_question(): void
    {
        $instructions = (string) (new WhatsappConversationAgent($this->activeConversation()))->instructions();

        $this->assertStringContainsString('PERSONALIZADA', $instructions);
        $this->assertStringContainsString('NOME DO NEGÓCIO', $instructions);
        $this->assertStringContainsString('Posso conversar', $instructions);
        $this->assertStringContainsString('NUNCA pergunte sobre o negócio', $instructions);
    }

    public function test_the_agent_instructions_include_the_dossier_notes(): void
    {
        $conversation = $this->activeConversation();
        OpportunityNote::query()->create([
            'user_id' => $conversation->user_id,
            'opportunity_id' => $conversation->opportunity_id,
            'author' => OpportunityNote::AUTHOR_AGENT,
            'body' => 'Lead pediu para retomar em uma semana.',
        ]);

        $instructions = (string) (new WhatsappConversationAgent($conversation->fresh()))->instructions();

        $this->assertStringContainsString('Dossiê do agente', $instructions);
        $this->assertStringContainsString('Lead pediu para retomar em uma semana.', $instructions);
    }

    private function activeConversation(): WhatsappConversation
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
            ->create(['status' => WhatsappConversationStatus::Active]);
    }
}
