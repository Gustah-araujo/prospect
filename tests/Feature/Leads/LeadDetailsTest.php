<?php

declare(strict_types=1);

namespace Tests\Feature\Leads;

use App\Enums\LeadCycleStatus;
use App\Enums\LeadEnrichmentRunStatus;
use App\Models\AgentConfig;
use App\Models\Contact;
use App\Models\LeadEnrichmentRun;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The leads board feeds the read-only details dialog: the decision reason
 * written by the enrichment agent and the latest enrichment dossier must be
 * exposed on the card payload.
 */
class LeadDetailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_exposes_the_decision_reason_and_the_latest_dossier(): void
    {
        $user = $this->owner();
        $lead = $this->makeLead($user, [
            'lead_status' => LeadCycleStatus::Rejected,
            'lead_reason' => 'Rede grande com departamento próprio de marketing.',
        ]);

        // Older run first: the resource must expose the LATEST one.
        LeadEnrichmentRun::factory()->forOpportunity($lead)->create([
            'status' => LeadEnrichmentRunStatus::Running,
            'findings' => ['summary' => 'run antiga', 'fit_score' => 5],
            'created_at' => now()->subMinutes(10),
        ]);

        LeadEnrichmentRun::factory()->forOpportunity($lead)->create([
            'status' => LeadEnrichmentRunStatus::Rejected,
            'attempts' => 2,
            'findings' => [
                'verdict' => 'nao_faz_sentido',
                'fit_score' => 20,
                'company_size' => 'grande rede',
                'summary' => 'Rede com estrutura interna.',
                'pains' => [],
                'signals' => ['presença digital forte'],
                'sources' => ['https://exemplo.com.br'],
            ],
            'finished_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Leads/Index', false)
                ->has('leads', 1)
                ->where('leads.0.lead_reason', 'Rede grande com departamento próprio de marketing.')
                ->where('leads.0.latest_enrichment_run.status', 'rejected')
                ->where('leads.0.latest_enrichment_run.verdict', 'nao_faz_sentido')
                ->where('leads.0.latest_enrichment_run.fit_score', 20)
                ->where('leads.0.latest_enrichment_run.company_size', 'grande rede')
                ->where('leads.0.latest_enrichment_run.summary', 'Rede com estrutura interna.')
                ->where('leads.0.latest_enrichment_run.signals.0', 'presença digital forte')
                ->where('leads.0.latest_enrichment_run.sources.0', 'https://exemplo.com.br')
                ->where('leads.0.latest_enrichment_run.attempts', 2));
    }

    public function test_funnel_index_also_exposes_the_qualified_lead_dossier(): void
    {
        $user = $this->owner();
        $lead = $this->makeLead($user, [
            'lead_status' => LeadCycleStatus::Qualified,
            'lead_reason' => 'Aderente ao perfil de SSMA.',
        ]);

        LeadEnrichmentRun::factory()->forOpportunity($lead)->create([
            'status' => LeadEnrichmentRunStatus::Qualified,
            'findings' => ['verdict' => 'faz_sentido', 'fit_score' => 88],
        ]);

        $this->actingAs($user)
            ->get(route('funnel.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Funnel/Index', false)
                ->has('opportunities', 1)
                ->where('opportunities.0.lead_reason', 'Aderente ao perfil de SSMA.')
                ->where('opportunities.0.latest_enrichment_run.verdict', 'faz_sentido')
                ->where('opportunities.0.latest_enrichment_run.fit_score', 88));
    }

    public function test_reason_and_dossier_are_null_when_nothing_was_recorded(): void
    {
        $user = $this->owner();
        $this->makeLead($user, ['lead_status' => LeadCycleStatus::NotEnriched]);

        $this->actingAs($user)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Leads/Index', false)
                ->has('leads', 1)
                ->where('leads.0.lead_reason', null)
                ->where('leads.0.latest_enrichment_run', null));
    }

    private function owner(): User
    {
        $user = User::factory()->create();
        AgentConfig::factory()->completed()->forUser($user)->create();

        return $user;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeLead(User $user, array $attributes): Opportunity
    {
        $contact = Contact::factory()->forUser($user)->create();

        return Opportunity::factory()->forContact($contact)->create(array_merge([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ], $attributes));
    }
}
