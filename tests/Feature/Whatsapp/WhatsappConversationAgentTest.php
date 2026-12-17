<?php

declare(strict_types=1);

namespace Tests\Feature\Whatsapp;

use App\Ai\Agents\WhatsappConversationAgent;
use App\Ai\Tools\LoadSalesSkill;
use App\Ai\Tools\MarkInterested;
use App\Ai\Tools\MarkRejected;
use App\Ai\Tools\RecordLeadNote;
use App\Ai\Tools\ScheduleFollowUp;
use App\Ai\Tools\ScheduleMessageToContact;
use App\Ai\Tools\SendWhatsappMessage;
use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use App\Enums\WhatsappConversationStatus;
use App\Models\AgentConfig;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\WhatsappConversation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The real conversation agent (not the scripted fake): its instructions must
 * be grounded on the owner's AgentConfig, the lead and the recent transcript,
 * and must state the D13 boundary. Instantiating it covers the prompt without
 * ever calling the LLM.
 */
class WhatsappConversationAgentTest extends TestCase
{
    use RefreshDatabase;

    public function test_instructions_ground_the_prompt_on_the_config_lead_and_transcript(): void
    {
        $user = User::factory()->create();

        AgentConfig::factory()->completed()->forUser($user)->create([
            'service_description' => 'Gestão de tráfego pago',
            'niches' => 'Moda e hotelaria',
            'tone_summary' => 'Direto e cordial',
            'style_examples' => [
                [
                    'id' => 'ex-1',
                    'scenario' => 'Lead perguntando preço',
                    'response' => 'Vou te conectar com quem cuida disso.',
                ],
            ],
        ]);

        $conversation = $this->conversationFor($user);

        $conversation->messages()->create([
            'message_key' => 'in-1',
            'from_me' => false,
            'body' => 'Olá, tenho interesse',
            'message_timestamp' => now()->subMinute(),
        ]);
        $conversation->messages()->create([
            'message_key' => 'out-1',
            'from_me' => true,
            'body' => 'Como posso ajudar?',
            'message_timestamp' => now(),
        ]);

        $instructions = (string) (new WhatsappConversationAgent($conversation))->instructions();

        $this->assertStringContainsString('Gestão de tráfego pago', $instructions);
        $this->assertStringContainsString('Moda e hotelaria', $instructions);
        $this->assertStringContainsString('Direto e cordial', $instructions);
        $this->assertStringContainsString('Lead perguntando preço', $instructions);
        $this->assertStringContainsString('Vera Vale', $instructions);
        $this->assertStringContainsString('[lead] Olá, tenho interesse', $instructions);
        $this->assertStringContainsString('[eu] Como posso ajudar?', $instructions);
        // The D13 boundary is explicit in the prompt.
        $this->assertStringContainsString('NUNCA', $instructions);
    }

    public function test_instructions_fall_back_when_config_and_transcript_are_missing(): void
    {
        $conversation = $this->conversationFor(User::factory()->create());

        $instructions = (string) (new WhatsappConversationAgent($conversation->fresh()))->instructions();

        $this->assertStringContainsString('Não informado.', $instructions);
        $this->assertStringContainsString('- Nenhum exemplo registrado.', $instructions);
        $this->assertStringContainsString('- Ainda não há mensagens.', $instructions);
    }

    public function test_tools_are_bound_to_the_conversation(): void
    {
        $tools = (new WhatsappConversationAgent(
            $this->conversationFor(User::factory()->create()),
        ))->tools();

        $this->assertCount(7, $tools);
        $this->assertInstanceOf(SendWhatsappMessage::class, $tools[0]);
        $this->assertInstanceOf(MarkInterested::class, $tools[1]);
        $this->assertInstanceOf(MarkRejected::class, $tools[2]);
        $this->assertInstanceOf(ScheduleFollowUp::class, $tools[3]);
        $this->assertInstanceOf(ScheduleMessageToContact::class, $tools[4]);
        $this->assertInstanceOf(RecordLeadNote::class, $tools[5]);
        $this->assertInstanceOf(LoadSalesSkill::class, $tools[6]);
    }

    private function conversationFor(User $user): WhatsappConversation
    {
        $lead = Opportunity::factory()
            ->forContact(Contact::factory()->for($user)->create([
                'name' => 'Vera Vale',
                'company' => 'Vale Studio',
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
