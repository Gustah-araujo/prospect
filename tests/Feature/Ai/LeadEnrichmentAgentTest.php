<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Ai\Agents\LeadEnrichmentAgent;
use App\Ai\Tools\FetchUrl;
use App\Ai\Tools\FindContactInfo;
use App\Ai\Tools\InstagramProfile;
use App\Ai\Tools\MetaAdLibrary;
use App\Ai\Tools\SaveEnrichment;
use App\Ai\Tools\SearchWeb;
use App\Ai\Tools\TransitionLead;
use App\Enums\LeadCycleStatus;
use App\Enums\LeadEnrichmentRunStatus;
use App\Models\AgentConfig;
use App\Models\Contact;
use App\Models\LeadEnrichmentRun;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Tools\ToolNameResolver;
use Tests\TestCase;

class LeadEnrichmentAgentTest extends TestCase
{
    use RefreshDatabase;

    public function test_instructions_cover_the_lead_context_and_the_research_workflow(): void
    {
        $run = $this->makeRun();

        $instructions = (string) (new LeadEnrichmentAgent($run))->instructions();

        foreach (['SearchWeb', 'FetchUrl', 'FindContactInfo', 'InstagramProfile', 'MetaAdLibrary', 'SaveEnrichment', 'TransitionLead'] as $toolName) {
            $this->assertStringContainsString($toolName, $instructions);
        }

        $this->assertStringContainsString('Criação de sites institucionais para pequenos negócios.', $instructions);
        $this->assertStringContainsString('Clínicas, restaurantes e escritórios de advocacia.', $instructions);
        $this->assertStringContainsString('Clínica Sorriso', $instructions);
        $this->assertStringContainsString('https://clinicasorriso.com.br', $instructions);
        $this->assertStringContainsString('parcimônia', $instructions);
        $this->assertStringContainsString('nunca invente', $instructions);
        $this->assertStringContainsString('máximo 3 buscas', $instructions);
        $this->assertStringContainsStringIgnoringCase('reason é OBRIGATÓRIO', $instructions);
    }

    public function test_agent_exposes_the_seven_tools_bound_to_the_run(): void
    {
        $run = $this->makeRun();
        $tools = [...(new LeadEnrichmentAgent($run))->tools()];

        $this->assertCount(7, $tools);
        $this->assertInstanceOf(SearchWeb::class, $tools[0]);
        $this->assertInstanceOf(FetchUrl::class, $tools[1]);
        $this->assertInstanceOf(FindContactInfo::class, $tools[2]);
        $this->assertInstanceOf(InstagramProfile::class, $tools[3]);
        $this->assertInstanceOf(MetaAdLibrary::class, $tools[4]);
        $this->assertInstanceOf(SaveEnrichment::class, $tools[5]);
        $this->assertInstanceOf(TransitionLead::class, $tools[6]);

        $this->assertSame('SearchWeb', ToolNameResolver::resolve($tools[0]));
        $this->assertSame('FetchUrl', ToolNameResolver::resolve($tools[1]));
        $this->assertSame('FindContactInfo', ToolNameResolver::resolve($tools[2]));
        $this->assertSame('InstagramProfile', ToolNameResolver::resolve($tools[3]));
        $this->assertSame('MetaAdLibrary', ToolNameResolver::resolve($tools[4]));
        $this->assertSame('SaveEnrichment', ToolNameResolver::resolve($tools[5]));
        $this->assertSame('TransitionLead', ToolNameResolver::resolve($tools[6]));

        $this->assertSame($run->id, $tools[3]->run->id);
        $this->assertSame($run->id, $tools[4]->run->id);
        $this->assertSame($run->id, $tools[5]->run->id);
        $this->assertSame($run->id, $tools[6]->run->id);
    }

    public function test_agent_returns_canned_response_and_remembers_the_conversation(): void
    {
        $run = $this->makeRun();

        LeadEnrichmentAgent::fake(['Lead enriquecido.']);

        $response = LeadEnrichmentAgent::make(run: $run)
            ->forUser($run->user)
            ->prompt('oi', provider: 'opencode');

        $this->assertSame('Lead enriquecido.', (string) $response);
        LeadEnrichmentAgent::assertPrompted('oi');
        $this->assertNotNull($response->conversationId);
        $this->assertDatabaseHas('agent_conversation_messages', [
            'conversation_id' => $response->conversationId,
            'role' => 'user',
            'content' => 'oi',
        ]);
    }

    private function makeRun(): LeadEnrichmentRun
    {
        $user = User::factory()->create();
        AgentConfig::factory()->completed()->forUser($user)->create([
            'service_description' => 'Criação de sites institucionais para pequenos negócios.',
            'niches' => 'Clínicas, restaurantes e escritórios de advocacia.',
        ]);

        $contact = Contact::factory()->forUser($user)->create([
            'name' => 'Clínica Sorriso',
            'metadata' => ['website' => 'https://clinicasorriso.com.br'],
        ]);

        $opportunity = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);

        return LeadEnrichmentRun::factory()->forOpportunity($opportunity)->create([
            'status' => LeadEnrichmentRunStatus::Running,
        ]);
    }
}
