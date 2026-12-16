<?php

declare(strict_types=1);

namespace Tests\Feature\Agents;

use App\Enums\LeadCycleStatus;
use App\Enums\LeadEnrichmentRunStatus;
use App\Enums\ProspectRunStatus;
use App\Jobs\EnrichLeadJob;
use App\Jobs\RunProspectAgentTurn;
use App\Models\AgentConfig;
use App\Models\Contact;
use App\Models\LeadEnrichmentRun;
use App\Models\Opportunity;
use App\Models\ProspectConfig;
use App\Models\ProspectRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Agents screen: the prospecting config + run history and the enrichment run
 * history, plus the dispatch buttons. Writes are gated by `agent.config`.
 */
class AgentControllerTest extends TestCase
{
    use RefreshDatabase;

    private function userWithCompletedConfig(): User
    {
        $user = User::factory()->create();

        AgentConfig::factory()->completed()->forUser($user)->create();

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function prospectConfigPayload(): array
    {
        return [
            'city' => 'Blumenau, SC',
            'keywords' => ['clínicas', 'restaurantes'],
            'params' => [
                'depth' => 5,
                'email' => true,
                'fast_mode' => false,
                'extra_reviews' => false,
                'max_time' => 600,
                'lang' => 'pt',
            ],
        ];
    }

    public function test_agents_screen_can_be_rendered(): void
    {
        $user = $this->userWithCompletedConfig();

        $this->actingAs($user)
            ->get(route('agent.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Agents/Index')
                ->where('config.city', '')
                ->where('config.keywords', [])
                ->where('prospectRuns', [])
                ->where('enrichmentRuns', []));
    }

    public function test_agents_screen_lists_only_the_owners_runs(): void
    {
        $owner = $this->userWithCompletedConfig();
        $other = $this->userWithCompletedConfig();

        ProspectRun::query()->create([
            'user_id' => $owner->id,
            'city' => 'Blumenau, SC',
            'keywords' => ['clínicas'],
            'status' => ProspectRunStatus::Completed,
            'imported_count' => 3,
            'skipped_count' => 1,
        ]);
        ProspectRun::query()->create([
            'user_id' => $other->id,
            'city' => 'Joinville, SC',
            'keywords' => ['academias'],
            'status' => ProspectRunStatus::Completed,
        ]);

        $contact = Contact::factory()->forUser($owner)->create();
        $opportunity = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);
        LeadEnrichmentRun::query()->create([
            'user_id' => $owner->id,
            'opportunity_id' => $opportunity->id,
            'contact_id' => $contact->id,
            'status' => LeadEnrichmentRunStatus::Qualified,
            'attempts' => 1,
        ]);

        $this->actingAs($owner)
            ->get(route('agent.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Agents/Index')
                ->has('prospectRuns', 1)
                ->where('prospectRuns.0.city', 'Blumenau, SC')
                ->has('enrichmentRuns', 1)
                ->where('enrichmentRuns.0.contact_name', $contact->name));
    }

    public function test_prospect_config_can_be_saved(): void
    {
        $user = $this->userWithCompletedConfig();

        $this->actingAs($user)
            ->put(route('agent.prospect-config'), $this->prospectConfigPayload())
            ->assertRedirect(route('agent.index'))
            ->assertSessionHas('success', 'Configuração de prospecção salva!');

        $this->assertDatabaseHas('prospect_configs', [
            'user_id' => $user->id,
            'city' => 'Blumenau, SC',
        ]);
    }

    public function test_prospect_config_requires_city_and_keywords(): void
    {
        $user = $this->userWithCompletedConfig();

        $this->actingAs($user)
            ->put(route('agent.prospect-config'), [
                ...$this->prospectConfigPayload(),
                'city' => '',
                'keywords' => [],
            ])
            ->assertInvalid([
                'city' => 'Informe a cidade da prospecção.',
                'keywords' => 'Informe ao menos um nicho.',
            ]);

        $this->assertDatabaseCount('prospect_configs', 0);
    }

    public function test_prospect_config_validates_the_scraper_params(): void
    {
        $user = $this->userWithCompletedConfig();

        $this->actingAs($user)
            ->put(route('agent.prospect-config'), [
                ...$this->prospectConfigPayload(),
                'params' => ['depth' => 99, 'max_time' => 5],
            ])
            ->assertInvalid(['params.depth', 'params.max_time']);
    }

    public function test_prospect_run_can_be_dispatched_from_the_saved_config(): void
    {
        Queue::fake();

        $user = $this->userWithCompletedConfig();
        ProspectConfig::factory()->forUser($user)->create([
            'city' => 'Blumenau, SC',
            'keywords' => ['clínicas'],
        ]);

        $this->actingAs($user)
            ->post(route('agent.prospect-run'))
            ->assertRedirect(route('agent.index'))
            ->assertSessionHas('success', 'Prospecção iniciada!');

        $this->assertDatabaseHas('prospect_runs', [
            'user_id' => $user->id,
            'city' => 'Blumenau, SC',
        ]);

        Queue::assertPushed(RunProspectAgentTurn::class);
    }

    public function test_prospect_dispatch_requires_a_saved_config(): void
    {
        Queue::fake();

        $user = $this->userWithCompletedConfig();

        $this->actingAs($user)
            ->post(route('agent.prospect-run'))
            ->assertRedirect(route('agent.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('prospect_runs', 0);
        Queue::assertNotPushed(RunProspectAgentTurn::class);
    }

    public function test_prospect_config_update_is_blocked_while_agent_config_is_pending(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('agent.prospect-config'), $this->prospectConfigPayload())
            ->assertForbidden();
    }

    public function test_prospect_dispatch_is_blocked_while_agent_config_is_pending(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('agent.prospect-run'))
            ->assertForbidden();
    }

    public function test_enrichment_run_can_be_dispatched_for_the_user(): void
    {
        Queue::fake();

        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->forUser($user)->create();
        Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);

        $this->actingAs($user)
            ->post(route('agent.enrichment-run'))
            ->assertRedirect(route('agent.index'))
            ->assertSessionHas('success', 'Enriquecimento disparado!');

        $this->assertDatabaseHas('lead_enrichment_runs', [
            'user_id' => $user->id,
        ]);

        Queue::assertPushed(EnrichLeadJob::class);
    }

    public function test_enrichment_dispatch_reports_when_no_lead_is_eligible(): void
    {
        Queue::fake();

        $user = $this->userWithCompletedConfig();

        $this->actingAs($user)
            ->post(route('agent.enrichment-run'))
            ->assertRedirect(route('agent.index'))
            ->assertSessionHas('error', 'Nenhum lead elegível para enriquecimento agora.');

        $this->assertDatabaseCount('lead_enrichment_runs', 0);
        Queue::assertNotPushed(EnrichLeadJob::class);
    }

    public function test_enrichment_dispatch_is_blocked_while_agent_config_is_pending(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('agent.enrichment-run'))
            ->assertForbidden();
    }
}
