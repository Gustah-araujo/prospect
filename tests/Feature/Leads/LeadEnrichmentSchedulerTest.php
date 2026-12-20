<?php

declare(strict_types=1);

namespace Tests\Feature\Leads;

use App\Ai\Agents\LeadEnrichmentAgent;
use App\Ai\Tools\SaveEnrichment;
use App\Ai\Tools\TransitionLead;
use App\Enums\LeadCycleStatus;
use App\Enums\LeadEnrichmentRunStatus;
use App\Jobs\EnrichLeadJob;
use App\Models\AgentConfig;
use App\Models\Contact;
use App\Models\LeadEnrichmentRun;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\LeadEnrichmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Ai\Tools\Request;
use RuntimeException;
use Tests\TestCase;

class LeadEnrichmentSchedulerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_claims_the_oldest_cold_lead_and_dispatches_the_job(): void
    {
        Queue::fake();

        [$older] = $this->makeLeads();

        $run = app(LeadEnrichmentService::class)->scheduleNext();

        $this->assertNotNull($run);
        $this->assertSame($older->id, $run->opportunity_id);
        $this->assertSame(LeadEnrichmentRunStatus::Running, $run->status);
        $this->assertSame(1, $run->attempts);

        Queue::assertPushed(EnrichLeadJob::class, fn (EnrichLeadJob $job): bool => $job->run->is($run));
    }

    public function test_it_does_nothing_when_no_cold_lead_exists(): void
    {
        Queue::fake();

        $this->assertNull(app(LeadEnrichmentService::class)->scheduleNext());

        Queue::assertNotPushed(EnrichLeadJob::class);
    }

    public function test_a_single_global_run_is_active_at_a_time(): void
    {
        Queue::fake();

        [$lead] = $this->makeLeads();
        LeadEnrichmentRun::factory()->forOpportunity($lead)->create([
            'status' => LeadEnrichmentRunStatus::Running,
            'started_at' => now(),
        ]);

        $this->assertNull(app(LeadEnrichmentService::class)->scheduleNext());

        Queue::assertNotPushed(EnrichLeadJob::class);
    }

    public function test_a_stale_running_run_is_closed_and_the_slot_freed(): void
    {
        Queue::fake();
        $this->travelTo(now()->subMinutes(30));

        [$lead] = $this->makeLeads();
        $stale = LeadEnrichmentRun::factory()->forOpportunity($lead)->create([
            'status' => LeadEnrichmentRunStatus::Running,
            'started_at' => now(),
        ]);

        $this->travelTo(now()->addMinutes(30));

        $run = app(LeadEnrichmentService::class)->scheduleNext();

        $this->assertNotNull($run);
        $this->assertNotSame($stale->id, $run->id);
        $this->assertSame(LeadEnrichmentRunStatus::Failed, $stale->refresh()->status);
        $this->assertSame('Tempo limite do enriquecimento excedido.', $stale->error);
    }

    public function test_a_lead_stops_being_chosen_after_three_failed_attempts(): void
    {
        Queue::fake();

        $lead = $this->makeLead();

        foreach ([1, 2, 3] as $attempt) {
            LeadEnrichmentRun::factory()->forOpportunity($lead)->create([
                'status' => LeadEnrichmentRunStatus::Failed,
                'attempts' => $attempt,
            ]);
        }

        $this->assertNull(app(LeadEnrichmentService::class)->scheduleNext());

        Queue::assertNotPushed(EnrichLeadJob::class);
    }

    public function test_it_counts_attempts_from_previous_failures(): void
    {
        Queue::fake();

        [$lead] = $this->makeLeads();

        LeadEnrichmentRun::factory()->forOpportunity($lead)->create([
            'status' => LeadEnrichmentRunStatus::Failed,
            'attempts' => 1,
        ]);

        $run = app(LeadEnrichmentService::class)->scheduleNext();

        $this->assertNotNull($run);
        $this->assertSame(2, $run->attempts);
    }

    public function test_it_skips_users_without_a_completed_agent_config(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        AgentConfig::factory()->forUser($user)->create(); // incomplete
        $contact = Contact::factory()->forUser($user)->create();
        Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);

        $this->assertNull(app(LeadEnrichmentService::class)->scheduleNext());
    }

    public function test_it_skips_leads_whose_contact_was_soft_deleted(): void
    {
        Queue::fake();

        $lead = $this->makeLead();
        $lead->contact->delete();

        $this->assertNull(app(LeadEnrichmentService::class)->scheduleNext());
    }

    public function test_daily_cap_skips_the_owner_once_reached(): void
    {
        Queue::fake();
        config(['lead_enrichment.daily_cap_per_user' => 1]);

        $lead = $this->makeLead();

        LeadEnrichmentRun::factory()->forOpportunity($lead)->create([
            'status' => LeadEnrichmentRunStatus::Qualified,
            'created_at' => now(),
        ]);

        $this->assertNull(app(LeadEnrichmentService::class)->scheduleNext());
    }

    public function test_service_marks_the_run_failed_when_the_agent_never_saves(): void
    {
        $run = LeadEnrichmentRun::factory()->forOpportunity($this->makeLead())->create([
            'status' => LeadEnrichmentRunStatus::Running,
        ]);

        LeadEnrichmentAgent::fake(['Não consegui investigar.']);

        app(LeadEnrichmentService::class)->run($run);

        $run->refresh();
        $this->assertSame(LeadEnrichmentRunStatus::Failed, $run->status);
        $this->assertSame('O agente não concluiu o enriquecimento.', $run->error);
        $this->assertNotNull($run->finished_at);
    }

    public function test_service_mirrors_the_transition_on_the_run_status(): void
    {
        $opportunity = $this->makeLead();
        $run = LeadEnrichmentRun::factory()->forOpportunity($opportunity)->create([
            'status' => LeadEnrichmentRunStatus::Running,
        ]);

        (new SaveEnrichment($run))->handle(new Request([
            'summary' => 'Aderente.',
            'verdict' => 'faz_sentido',
        ]));
        (new TransitionLead($run))->handle(new Request([
            'target' => 'qualificado',
            'reason' => 'Aderente ao perfil.',
        ]));

        LeadEnrichmentAgent::fake(['Pronto.']);

        app(LeadEnrichmentService::class)->run($run);

        $run->refresh();
        $this->assertSame(LeadEnrichmentRunStatus::Qualified, $run->status);
        $this->assertNull($run->error);
    }

    public function test_service_applies_the_verdict_when_the_agent_saves_without_transitioning(): void
    {
        $opportunity = $this->makeLead();
        $run = LeadEnrichmentRun::factory()->forOpportunity($opportunity)->create([
            'status' => LeadEnrichmentRunStatus::Running,
        ]);

        (new SaveEnrichment($run))->handle(new Request([
            'summary' => 'Aderente ao perfil.',
            'verdict' => 'faz_sentido',
        ]));

        LeadEnrichmentAgent::fake(['Pronto.']);

        app(LeadEnrichmentService::class)->run($run);

        $run->refresh();
        $opportunity->refresh();

        $this->assertSame(LeadEnrichmentRunStatus::Qualified, $run->status);
        $this->assertSame(LeadCycleStatus::Qualified, $opportunity->lead_status);
        $this->assertSame('Aderente ao perfil.', $opportunity->lead_reason);
    }

    public function test_service_rejects_when_the_agent_saves_a_negative_verdict_without_transitioning(): void
    {
        $opportunity = $this->makeLead();
        $run = LeadEnrichmentRun::factory()->forOpportunity($opportunity)->create([
            'status' => LeadEnrichmentRunStatus::Running,
        ]);

        (new SaveEnrichment($run))->handle(new Request([
            'summary' => 'Fora do perfil.',
            'verdict' => 'nao_faz_sentido',
        ]));

        LeadEnrichmentAgent::fake(['Pronto.']);

        app(LeadEnrichmentService::class)->run($run);

        $run->refresh();
        $opportunity->refresh();

        $this->assertSame(LeadEnrichmentRunStatus::Rejected, $run->status);
        $this->assertSame(LeadCycleStatus::Rejected, $opportunity->lead_status);
        $this->assertSame('Fora do perfil.', $opportunity->lead_reason);
    }

    public function test_service_ignores_terminal_runs(): void
    {
        $opportunity = $this->makeLead();
        $run = LeadEnrichmentRun::factory()->forOpportunity($opportunity)->create([
            'status' => LeadEnrichmentRunStatus::Qualified,
        ]);

        LeadEnrichmentAgent::fake(['não deve rodar']);

        app(LeadEnrichmentService::class)->run($run);

        LeadEnrichmentAgent::assertNeverPrompted();
    }

    public function test_job_records_the_failure_when_the_turn_throws(): void
    {
        $opportunity = $this->makeLead();
        $run = LeadEnrichmentRun::factory()->forOpportunity($opportunity)->create([
            'status' => LeadEnrichmentRunStatus::Running,
        ]);

        $service = $this->mock(LeadEnrichmentService::class);
        $service->shouldReceive('run')->andThrow(new RuntimeException('explodiu'));

        (new EnrichLeadJob($run))->handle(app(LeadEnrichmentService::class));

        $run->refresh();
        $this->assertSame(LeadEnrichmentRunStatus::Failed, $run->status);
        $this->assertSame('explodiu', $run->error);
    }

    /**
     * @return array{0: Opportunity, 1?: Opportunity}
     */
    private function makeLeads(): array
    {
        $first = $this->makeLead(['position' => 0]);
        $second = $this->makeLead(['position' => 1]);

        return [$first, $second];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeLead(array $attributes = []): Opportunity
    {
        $user = User::factory()->create();
        AgentConfig::factory()->completed()->forUser($user)->create();
        $contact = Contact::factory()->forUser($user)->create();

        return Opportunity::factory()->forContact($contact)->create(array_merge([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ], $attributes));
    }
}
