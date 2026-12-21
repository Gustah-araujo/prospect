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

/**
 * Fila de enriquecimento: `enqueueNext` cria runs `pending` (uma por
 * acionamento, sem duplicar lead que já espera/está rodando) e
 * `dispatchNext` inicia a run pendente mais antiga quando o slot global
 * está livre — cancelando runs cujo lead deixou de ser frio. O job drena
 * a fila ao terminar.
 */
class LeadEnrichmentSchedulerTest extends TestCase
{
    use RefreshDatabase;

    public function test_enqueue_creates_a_pending_run_for_the_oldest_cold_lead(): void
    {
        Queue::fake();

        [$older] = $this->makeLeads();

        $run = app(LeadEnrichmentService::class)->enqueueNext();

        $this->assertNotNull($run);
        $this->assertSame($older->id, $run->opportunity_id);
        $this->assertSame(LeadEnrichmentRunStatus::Pending, $run->status);
        $this->assertSame(1, $run->attempts);
        $this->assertNull($run->started_at);

        Queue::assertNotPushed(EnrichLeadJob::class);
    }

    public function test_enqueue_does_nothing_when_no_cold_lead_exists(): void
    {
        Queue::fake();

        $this->assertNull(app(LeadEnrichmentService::class)->enqueueNext());

        Queue::assertNotPushed(EnrichLeadJob::class);
    }

    public function test_dispatch_starts_the_oldest_pending_run_when_no_run_is_active(): void
    {
        Queue::fake();

        [$lead] = $this->makeLeads();
        $pending = LeadEnrichmentRun::factory()->forOpportunity($lead)->create([
            'status' => LeadEnrichmentRunStatus::Pending,
            'started_at' => null,
        ]);

        $run = app(LeadEnrichmentService::class)->dispatchNext();

        $this->assertNotNull($run);
        $this->assertSame($pending->id, $run->id);
        $this->assertSame(LeadEnrichmentRunStatus::Running, $run->refresh()->status);
        $this->assertNotNull($run->started_at);

        Queue::assertPushed(EnrichLeadJob::class, fn (EnrichLeadJob $job): bool => $job->run->is($pending));
    }

    public function test_dispatch_does_nothing_when_no_pending_run_exists(): void
    {
        Queue::fake();

        $this->makeLeads();

        $this->assertNull(app(LeadEnrichmentService::class)->dispatchNext());

        Queue::assertNotPushed(EnrichLeadJob::class);
    }

    public function test_enqueue_queues_the_next_cold_lead_while_another_run_is_active(): void
    {
        Queue::fake();

        [$first, $second] = $this->makeLeads();
        LeadEnrichmentRun::factory()->forOpportunity($first)->create([
            'status' => LeadEnrichmentRunStatus::Running,
            'started_at' => now(),
        ]);

        $run = app(LeadEnrichmentService::class)->enqueueNext();

        $this->assertNotNull($run);
        $this->assertSame($second->id, $run->opportunity_id);
        $this->assertSame(LeadEnrichmentRunStatus::Pending, $run->status);

        Queue::assertNotPushed(EnrichLeadJob::class);
    }

    public function test_enqueue_does_not_duplicate_a_lead_that_already_has_a_pending_run(): void
    {
        Queue::fake();

        $this->makeLead();

        $first = app(LeadEnrichmentService::class)->enqueueNext();
        $second = app(LeadEnrichmentService::class)->enqueueNext();

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertDatabaseCount('lead_enrichment_runs', 1);
    }

    public function test_enqueue_does_not_duplicate_a_lead_that_already_has_a_running_run(): void
    {
        Queue::fake();

        $lead = $this->makeLead();
        LeadEnrichmentRun::factory()->forOpportunity($lead)->create([
            'status' => LeadEnrichmentRunStatus::Running,
            'started_at' => now(),
        ]);

        $this->assertNull(app(LeadEnrichmentService::class)->enqueueNext());

        $this->assertDatabaseCount('lead_enrichment_runs', 1);
    }

    public function test_dispatch_does_nothing_while_a_run_is_active(): void
    {
        Queue::fake();

        [$first, $second] = $this->makeLeads();
        LeadEnrichmentRun::factory()->forOpportunity($first)->create([
            'status' => LeadEnrichmentRunStatus::Running,
            'started_at' => now(),
        ]);
        $pending = LeadEnrichmentRun::factory()->forOpportunity($second)->create([
            'status' => LeadEnrichmentRunStatus::Pending,
            'started_at' => null,
        ]);

        $this->assertNull(app(LeadEnrichmentService::class)->dispatchNext());

        $this->assertSame(LeadEnrichmentRunStatus::Pending, $pending->refresh()->status);
        Queue::assertNotPushed(EnrichLeadJob::class);
    }

    public function test_dispatch_cancels_a_pending_run_whose_lead_is_no_longer_cold_and_starts_the_next(): void
    {
        Queue::fake();

        [$first, $second] = $this->makeLeads();
        $cancelled = LeadEnrichmentRun::factory()->forOpportunity($first)->create([
            'status' => LeadEnrichmentRunStatus::Pending,
            'started_at' => null,
            'created_at' => now()->subMinute(),
        ]);
        $next = LeadEnrichmentRun::factory()->forOpportunity($second)->create([
            'status' => LeadEnrichmentRunStatus::Pending,
            'started_at' => null,
            'created_at' => now(),
        ]);

        $first->forceFill(['lead_status' => LeadCycleStatus::Enriched])->save();

        $run = app(LeadEnrichmentService::class)->dispatchNext();

        $this->assertNotNull($run);
        $this->assertSame($next->id, $run->id);
        $this->assertSame(LeadEnrichmentRunStatus::Cancelled, $cancelled->refresh()->status);
        $this->assertSame('Lead não está mais elegível para enriquecimento.', $cancelled->error);

        Queue::assertPushed(EnrichLeadJob::class, fn (EnrichLeadJob $job): bool => $job->run->is($next));
    }

    public function test_a_stale_running_run_is_closed_and_the_next_pending_run_is_dispatched(): void
    {
        Queue::fake();
        $this->travelTo(now()->subMinutes(30));

        [$lead] = $this->makeLeads();
        $stale = LeadEnrichmentRun::factory()->forOpportunity($lead)->create([
            'status' => LeadEnrichmentRunStatus::Running,
            'started_at' => now(),
        ]);

        $this->travelTo(now()->addMinutes(30));
        $pending = LeadEnrichmentRun::factory()->forOpportunity($this->makeLead())->create([
            'status' => LeadEnrichmentRunStatus::Pending,
            'started_at' => null,
        ]);

        $run = app(LeadEnrichmentService::class)->dispatchNext();

        $this->assertNotNull($run);
        $this->assertSame($pending->id, $run->id);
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

        $this->assertNull(app(LeadEnrichmentService::class)->enqueueNext());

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

        $run = app(LeadEnrichmentService::class)->enqueueNext();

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

        $this->assertNull(app(LeadEnrichmentService::class)->enqueueNext());
    }

    public function test_it_skips_leads_whose_contact_was_soft_deleted(): void
    {
        Queue::fake();

        $lead = $this->makeLead();
        $lead->contact->delete();

        $this->assertNull(app(LeadEnrichmentService::class)->enqueueNext());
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

        $this->assertNull(app(LeadEnrichmentService::class)->enqueueNext());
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
        $service->shouldReceive('dispatchNext');

        (new EnrichLeadJob($run))->handle(app(LeadEnrichmentService::class));

        $run->refresh();
        $this->assertSame(LeadEnrichmentRunStatus::Failed, $run->status);
        $this->assertSame('explodiu', $run->error);
    }

    public function test_job_dispatches_the_next_pending_run_after_finishing(): void
    {
        Queue::fake();

        [$first, $second] = $this->makeLeads();
        $running = LeadEnrichmentRun::factory()->forOpportunity($first)->create([
            'status' => LeadEnrichmentRunStatus::Running,
            'started_at' => now(),
        ]);
        $pending = LeadEnrichmentRun::factory()->forOpportunity($second)->create([
            'status' => LeadEnrichmentRunStatus::Pending,
            'started_at' => null,
        ]);

        LeadEnrichmentAgent::fake(['Não consegui investigar.']);

        (new EnrichLeadJob($running))->handle(app(LeadEnrichmentService::class));

        $this->assertSame(LeadEnrichmentRunStatus::Failed, $running->refresh()->status);
        $this->assertSame(LeadEnrichmentRunStatus::Running, $pending->refresh()->status);

        Queue::assertPushed(EnrichLeadJob::class, fn (EnrichLeadJob $job): bool => $job->run->is($pending));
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
