<?php

declare(strict_types=1);

namespace Tests\Feature\Whatsapp;

use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use App\Enums\WhatsappConversationStatus;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class WhatsappConversationTest extends TestCase
{
    public function test_whatsapp_conversation_status_has_ptbr_labels_and_semantics(): void
    {
        $this->assertSame('queued', WhatsappConversationStatus::Queued->value);
        $this->assertSame('active', WhatsappConversationStatus::Active->value);
        $this->assertSame('escalated', WhatsappConversationStatus::Escalated->value);
        $this->assertSame('rejected', WhatsappConversationStatus::Rejected->value);
        $this->assertSame('failed', WhatsappConversationStatus::Failed->value);

        $this->assertSame('Enfileirada', WhatsappConversationStatus::Queued->label());
        $this->assertSame('Em conversa', WhatsappConversationStatus::Active->label());
        $this->assertSame('Escalada', WhatsappConversationStatus::Escalated->label());
        $this->assertSame('Reprovada', WhatsappConversationStatus::Rejected->label());
        $this->assertSame('Falhou', WhatsappConversationStatus::Failed->label());

        $this->assertTrue(WhatsappConversationStatus::Queued->isActive());
        $this->assertTrue(WhatsappConversationStatus::Active->isActive());
        $this->assertFalse(WhatsappConversationStatus::Escalated->isActive());
        $this->assertFalse(WhatsappConversationStatus::Rejected->isActive());
        $this->assertFalse(WhatsappConversationStatus::Failed->isActive());

        $this->assertFalse(WhatsappConversationStatus::Queued->isTerminal());
        $this->assertFalse(WhatsappConversationStatus::Active->isTerminal());
        $this->assertTrue(WhatsappConversationStatus::Escalated->isTerminal());
        $this->assertTrue(WhatsappConversationStatus::Rejected->isTerminal());
        $this->assertTrue(WhatsappConversationStatus::Failed->isTerminal());
    }

    public function test_factory_creates_a_conversation_in_every_state(): void
    {
        foreach (WhatsappConversationStatus::cases() as $status) {
            $conversation = WhatsappConversation::factory()
                ->{strtolower($status->name)}()
                ->create();

            $this->assertDatabaseHas('whatsapp_conversations', [
                'id' => $conversation->id,
                'status' => $status->value,
                'target_jid' => '5511999999999',
                'turn_count' => 0,
                'pending_since' => null,
                'decision_reason' => null,
                'decided_at' => null,
                'started_at' => null,
                'finished_at' => null,
            ]);
            $this->assertSame($status, $conversation->status);
        }
    }

    public function test_factory_default_is_active_and_hangs_the_lead_and_number_from_the_same_owner(): void
    {
        $conversation = WhatsappConversation::factory()->create();

        $this->assertSame(WhatsappConversationStatus::Active, $conversation->status);
        $this->assertSame('5511999999999', $conversation->target_jid);
        $this->assertNull($conversation->conversation_id);
        $this->assertNull($conversation->summary);

        // The lead and the WhatsApp number must belong to the conversation's
        // owner: the webhook resolves the user through the number and the
        // contact service checks the user's connected number.
        $this->assertTrue($conversation->user->exists);
        $this->assertTrue($conversation->opportunity->user->is($conversation->user));
        $this->assertTrue($conversation->whatsappNumber->user->is($conversation->user));
    }

    public function test_factory_for_opportunity_mirrors_the_lead_owner(): void
    {
        $user = User::factory()->create();
        $opportunity = Opportunity::factory()
            ->forContact(Contact::factory()->for($user)->create())
            ->create();

        $conversation = WhatsappConversation::factory()->forOpportunity($opportunity)->create();

        $this->assertTrue($conversation->opportunity->is($opportunity));
        $this->assertSame($user->id, $conversation->user_id);
        $this->assertSame($user->id, $conversation->whatsappNumber->user_id);
    }

    public function test_conversation_casts_status_counter_and_lock_timestamps(): void
    {
        $conversation = WhatsappConversation::factory()->create([
            'turn_count' => '4',
            'pending_since' => '2026-12-16 10:30:00',
            'started_at' => '2026-12-16 10:00:00',
        ]);

        $this->assertSame(4, $conversation->turn_count);
        $this->assertInstanceOf(Carbon::class, $conversation->pending_since);
        $this->assertInstanceOf(Carbon::class, $conversation->started_at);
        $this->assertSame('2026-12-16 10:30:00', $conversation->pending_since->format('Y-m-d H:i:s'));
    }

    public function test_active_scope_returns_only_queued_and_active_conversations(): void
    {
        $queued = WhatsappConversation::factory()->queued()->create();
        $active = WhatsappConversation::factory()->create();
        WhatsappConversation::factory()->escalated()->create();
        WhatsappConversation::factory()->rejected()->create();
        WhatsappConversation::factory()->failed()->create();

        $activeIds = WhatsappConversation::query()->active()->pluck('id')->all();

        $this->assertEqualsCanonicalizing([$queued->id, $active->id], $activeIds);
    }

    public function test_opportunity_has_many_whatsapp_conversations(): void
    {
        $conversation = WhatsappConversation::factory()->create();
        $opportunity = $conversation->opportunity;

        $this->assertTrue($opportunity->whatsappConversations->first()->is($conversation));
        $this->assertSame($opportunity->id, $conversation->opportunity_id);
        $this->assertSame($opportunity->contact_id, $conversation->contact_id);

        // A lead can have several conversations — one per linked contact.
        $otherContact = Contact::factory()->for($opportunity->user)->create();
        WhatsappConversation::factory()
            ->for($opportunity)
            ->create(['contact_id' => $otherContact->id]);

        $this->assertSame(2, $opportunity->whatsappConversations()->count());
    }

    public function test_deleting_a_conversation_deletes_its_messages(): void
    {
        $conversation = WhatsappConversation::factory()->create();
        $message = $conversation->messages()->create([
            'message_key' => '3EB0E9B1C2D3',
            'body' => 'Olá, tenho interesse',
            'message_timestamp' => '2026-12-16 10:00:00',
        ]);

        $conversation->delete();

        $this->assertDatabaseMissing('whatsapp_messages', ['id' => $message->id]);
    }

    public function test_board_scopes_eager_load_the_whatsapp_conversation(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();

        $qualified = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::Qualified,
            'position' => 0,
        ]);
        $conversation = WhatsappConversation::factory()->forOpportunity($qualified)->create();
        $common = Opportunity::factory()->forContact($contact)->create(['position' => 1]);
        $rejected = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::Rejected,
            'position' => 0,
        ]);

        $board = Opportunity::query()->forBoard($user)->get();
        $leads = Opportunity::query()->forLeadsBoard($user)->get();

        $board->each(fn (Opportunity $opportunity) => $this->assertTrue($opportunity->relationLoaded('whatsappConversations')));
        $leads->each(fn (Opportunity $opportunity) => $this->assertTrue($opportunity->relationLoaded('whatsappConversations')));

        $this->assertTrue($board->find($qualified->id)->whatsappConversations->first()->is($conversation));
        $this->assertCount(0, $board->find($common->id)->whatsappConversations);
        $this->assertCount(0, $leads->find($rejected->id)->whatsappConversations);
    }

    public function test_message_belongs_to_a_conversation_and_dedups_by_key(): void
    {
        $conversation = WhatsappConversation::factory()->create();

        $inbound = WhatsappMessage::query()->create([
            'whatsapp_conversation_id' => $conversation->id,
            'message_key' => '3EB0E9B1C2D3',
            'from_me' => false,
            'body' => 'Olá, tenho interesse',
            'message_timestamp' => '2026-12-16 10:00:00',
        ]);
        $outbound = $conversation->messages()->create([
            'message_key' => '3EB0E9B1C2D4',
            'from_me' => true,
            'body' => 'Ótimo! Podemos conversar?',
            'status' => 'sent',
            'message_timestamp' => '2026-12-16 10:00:05',
        ]);

        $this->assertTrue($inbound->conversation->is($conversation));
        $this->assertTrue($outbound->conversation->is($conversation));
        $this->assertSame(
            [$inbound->id, $outbound->id],
            $conversation->messages()->orderBy('message_timestamp')->pluck('id')->all(),
        );

        $this->assertFalse($inbound->from_me);
        $this->assertNull($inbound->media_type);
        $this->assertNull($inbound->status);
        $this->assertTrue($outbound->from_me);
        $this->assertInstanceOf(Carbon::class, $inbound->message_timestamp);
        $this->assertDatabaseHas('whatsapp_messages', ['id' => $inbound->id, 'from_me' => 0]);

        // Webhook retries must not duplicate a message.
        $this->expectException(QueryException::class);

        $conversation->messages()->create([
            'message_key' => '3EB0E9B1C2D3',
            'body' => 'Olá, tenho interesse',
            'message_timestamp' => '2026-12-16 10:00:00',
        ]);
    }

    public function test_the_funnel_includes_a_lead_rejected_as_lost(): void
    {
        $user = User::factory()->create();

        // A lead the agent rejected is `lost` in the funnel and `reprovado`
        // in the leads board: it must show in the funnel's "Perdido" column.
        $rejected = Opportunity::factory()
            ->forContact(Contact::factory()->for($user)->create())
            ->create([
                'stage' => OpportunityStage::Lost,
                'lead_status' => LeadCycleStatus::Rejected,
            ]);

        // A lead rejected before qualification (not lost) stays out.
        $preQualificationRejected = Opportunity::factory()
            ->forContact(Contact::factory()->for($user)->create())
            ->create([
                'stage' => OpportunityStage::New,
                'lead_status' => LeadCycleStatus::Rejected,
            ]);

        $boardIds = Opportunity::query()->forBoard($user)->pluck('id')->all();

        $this->assertContains($rejected->id, $boardIds);
        $this->assertNotContains($preQualificationRejected->id, $boardIds);
    }
}
