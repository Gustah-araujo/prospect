<?php

declare(strict_types=1);

namespace Tests\Feature\Leads;

use App\Enums\LeadCycleStatus;
use App\Enums\LeadEnrichmentRunStatus;
use App\Jobs\EnrichLeadJob;
use App\Models\AgentConfig;
use App\Models\Contact;
use App\Models\LeadEnrichmentRun;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Enriquecimento por lead (botão "Enriquecer" no card): o owner enfileira
 * UMA run para aquele lead específico. Com o slot livre ela já inicia; com
 * outro run ativo fica `pending`. A rota segue a mesma propriedade/gate das
 * demais mutações do board (404 escopado + `agent.config`).
 */
class LeadEnrichmentRouteTest extends TestCase
{
    use RefreshDatabase;

    private function userWithCompletedConfig(): User
    {
        $user = User::factory()->create();

        AgentConfig::factory()->completed()->forUser($user)->create();

        return $user;
    }

    private function coldLead(User $user): Opportunity
    {
        $contact = Contact::factory()->forUser($user)->create();

        return Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);
    }

    /**
     * @param  callable(): TestResponse  $request
     */
    private function assertBlockedByAgentGate(callable $request): void
    {
        $this->withoutExceptionHandling();

        try {
            $request();
            $this->fail('Expected the agent-config gate to block the request with 403.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
            $this->assertSame('Configure o agente para liberar as ações do sistema.', $exception->getMessage());
        }
    }

    public function test_owner_can_enqueue_an_enrichment_for_a_specific_cold_lead(): void
    {
        Queue::fake();

        $user = $this->userWithCompletedConfig();
        $lead = $this->coldLead($user);

        $this->actingAs($user)
            ->post(route('leads.enrich', $lead))
            ->assertRedirect(route('leads.index'))
            ->assertSessionHas('success', 'Enriquecimento disparado!');

        $this->assertDatabaseHas('lead_enrichment_runs', [
            'user_id' => $user->id,
            'opportunity_id' => $lead->id,
            'status' => LeadEnrichmentRunStatus::Running->value,
        ]);

        Queue::assertPushed(EnrichLeadJob::class);
    }

    public function test_enqueueing_a_specific_lead_while_another_run_is_active_leaves_it_pending(): void
    {
        Queue::fake();

        $user = $this->userWithCompletedConfig();
        $runningLead = $this->coldLead($user);
        $queuedLead = $this->coldLead($user);

        LeadEnrichmentRun::factory()->forOpportunity($runningLead)->create([
            'status' => LeadEnrichmentRunStatus::Running,
            'started_at' => now(),
        ]);

        $this->actingAs($user)
            ->post(route('leads.enrich', $queuedLead))
            ->assertRedirect(route('leads.index'))
            ->assertSessionHas('success', 'Enriquecimento disparado!');

        $this->assertDatabaseHas('lead_enrichment_runs', [
            'user_id' => $user->id,
            'opportunity_id' => $queuedLead->id,
            'status' => LeadEnrichmentRunStatus::Pending->value,
        ]);

        Queue::assertNotPushed(EnrichLeadJob::class);
    }

    public function test_user_cannot_enrich_another_users_lead(): void
    {
        Queue::fake();

        $user = $this->userWithCompletedConfig();
        $foreignLead = $this->coldLead(User::factory()->create());

        $this->actingAs($user)
            ->post(route('leads.enrich', $foreignLead))
            ->assertNotFound();

        $this->assertDatabaseCount('lead_enrichment_runs', 0);
    }

    public function test_enrich_is_forbidden_without_agent_config(): void
    {
        $user = User::factory()->create();
        $lead = $this->coldLead($user);

        $this->assertBlockedByAgentGate(
            fn () => $this->actingAs($user)->post(route('leads.enrich', $lead)),
        );

        $this->assertDatabaseCount('lead_enrichment_runs', 0);
    }

    public function test_enrich_rejects_a_lead_that_is_no_longer_cold(): void
    {
        Queue::fake();

        $user = $this->userWithCompletedConfig();
        $lead = $this->coldLead($user);
        $lead->forceFill(['lead_status' => LeadCycleStatus::Qualified])->save();

        $this->actingAs($user)
            ->post(route('leads.enrich', $lead))
            ->assertRedirect(route('leads.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('lead_enrichment_runs', 0);
    }

    public function test_enrich_does_not_duplicate_a_lead_that_is_already_queued(): void
    {
        Queue::fake();

        $user = $this->userWithCompletedConfig();
        $lead = $this->coldLead($user);

        LeadEnrichmentRun::factory()->forOpportunity($lead)->create([
            'status' => LeadEnrichmentRunStatus::Pending,
            'started_at' => null,
        ]);

        $this->actingAs($user)
            ->post(route('leads.enrich', $lead))
            ->assertRedirect(route('leads.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('lead_enrichment_runs', 1);
    }
}
