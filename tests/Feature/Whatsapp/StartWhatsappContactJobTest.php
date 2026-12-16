<?php

declare(strict_types=1);

namespace Tests\Feature\Whatsapp;

use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use App\Enums\WhatsappConversationStatus;
use App\Jobs\StartWhatsappContactJob;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Services\EvolutionClient;
use App\Services\WhatsappConversationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The contact job is a thin wrapper over the conversation service; this test
 * exercises the job's own handle() path (the scripted agent sends the opening
 * message and the conversation becomes active).
 */
class StartWhatsappContactJobTest extends TestCase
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

    public function test_the_job_runs_the_opening_turn_and_marks_the_conversation_active(): void
    {
        $conversation = $this->queuedConversation();

        (new StartWhatsappContactJob($conversation))
            ->handle(app(WhatsappConversationService::class));

        $conversation->refresh();

        $this->assertSame(WhatsappConversationStatus::Active, $conversation->status);
        $this->assertNotNull($conversation->started_at);
        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_conversation_id' => $conversation->id,
            'from_me' => 1,
        ]);
    }

    private function queuedConversation(): WhatsappConversation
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
            ->create(['status' => WhatsappConversationStatus::Queued]);
    }
}
