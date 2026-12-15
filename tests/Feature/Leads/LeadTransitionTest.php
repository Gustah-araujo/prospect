<?php

declare(strict_types=1);

namespace Tests\Feature\Leads;

use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use App\Models\AgentConfig;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * LEAD-02/03 (backend half): the leads board view is owner-scoped and the
 * manual cycle transitions persist with column compaction — qualifying a
 * lead promotes it to the funnel "new" column, while terminal statuses
 * freeze the card. The Leads/Index page itself is delivered by T11 (the
 * Inertia component name is asserted, not the file).
 */
class LeadTransitionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * User whose agent config is complete — required to pass the
     * `agent.config` read-only gate on mutation routes (CONF-03).
     */
    private function userWithCompletedConfig(): User
    {
        $user = User::factory()->create();

        AgentConfig::factory()->completed()->forUser($user)->create();

        return $user;
    }

    /**
     * Run a request that must be blocked by the agent-config gate and
     * assert the exact 403 status + pt-BR message.
     *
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

    public function test_leads_screen_can_be_rendered_with_an_empty_board(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                // Component file itself is delivered by T11; assert the name only.
                ->component('Leads/Index', false)
                ->has('leads', 0));
    }

    public function test_leads_board_props_are_scoped_to_the_owner_and_the_cycle_states(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create(['name' => 'Vera Vale']);

        $enriched = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::Enriched,
            'position' => 0,
        ]);
        $notEnrichedFirst = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);
        $notEnrichedSecond = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 1,
        ]);
        $rejected = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::Rejected,
            'position' => 0,
        ]);

        // A qualified lead now appears on BOTH boards (funnel + leads) —
        // here it is a read-only record of the promotion.
        $qualified = Opportunity::factory()->forContact($contact)->create([
            'stage' => OpportunityStage::New,
            'lead_status' => LeadCycleStatus::Qualified,
        ]);
        // Plain funnel cards stay out of the leads board.
        Opportunity::factory()->forContact($contact)->create([
            'stage' => OpportunityStage::Contacted,
        ]);

        // ...and another user's lead.
        $other = User::factory()->create();
        $otherContact = Contact::factory()->for($other)->create();
        Opportunity::factory()->forContact($otherContact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
        ]);

        $this->actingAs($user)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Leads/Index', false)
                ->has('leads', 5)
                // Alphabetical lead_status order (enriquecido,
                // nao_enriquecido, qualificado, reprovado) with position
                // tiebreak.
                ->where('leads.0.id', (string) $enriched->id)
                ->where('leads.1.id', (string) $notEnrichedFirst->id)
                ->where('leads.2.id', (string) $notEnrichedSecond->id)
                ->where('leads.3.id', (string) $qualified->id)
                ->where('leads.4.id', (string) $rejected->id)
                // The nested contact is eager-loaded by forLeadsBoard.
                ->where('leads.0.contact.name', 'Vera Vale'));
    }

    public function test_transition_from_not_enriched_to_enriched_persists_with_column_compaction(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();

        $first = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);
        $moved = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 1,
        ]);
        $below = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 2,
        ]);
        $enrichedFirst = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::Enriched,
            'position' => 0,
        ]);
        $enrichedSecond = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::Enriched,
            'position' => 1,
        ]);

        $this->actingAs($user)->patch(route('leads.transition', $moved), [
            'cycle_status' => 'enriquecido',
            'position' => 1,
        ])->assertRedirect(route('leads.index'));

        // The moved lead lands in the enriquecido column at position 1.
        $this->assertDatabaseHas('opportunities', [
            'id' => $moved->id,
            'lead_status' => LeadCycleStatus::Enriched->value,
            'position' => 1,
            'closed_at' => null,
        ]);

        // Origin compaction: the card below shifts up; the first stays.
        $this->assertDatabaseHas('opportunities', ['id' => $below->id, 'position' => 1]);
        $this->assertDatabaseHas('opportunities', ['id' => $first->id, 'position' => 0]);

        // Target shift: the enriched card at position >= 1 shifts down.
        $this->assertDatabaseHas('opportunities', ['id' => $enrichedFirst->id, 'position' => 0]);
        $this->assertDatabaseHas('opportunities', ['id' => $enrichedSecond->id, 'position' => 2]);

        // Reload via the board: the moved lead shows its new status.
        $this->actingAs($user)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Leads/Index', false)
                ->where('leads.1.id', (string) $moved->id)
                ->where('leads.1.lead_status', 'enriquecido'));
    }

    public function test_transition_to_rejected_persists_without_closing_the_lead(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();

        $moved = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);
        $rejectedFirst = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::Rejected,
            'position' => 0,
        ]);

        $this->actingAs($user)->patch(route('leads.transition', $moved), [
            'cycle_status' => 'reprovado',
            'position' => 0,
        ])->assertRedirect(route('leads.index'));

        // The lead lands in reprovado; it is NOT a funnel terminal, so
        // closed_at stays null.
        $this->assertDatabaseHas('opportunities', [
            'id' => $moved->id,
            'lead_status' => LeadCycleStatus::Rejected->value,
            'position' => 0,
            'closed_at' => null,
        ]);

        // Target shift: the existing rejected card moves down.
        $this->assertDatabaseHas('opportunities', ['id' => $rejectedFirst->id, 'position' => 1]);

        // Rejected is terminal only in the leads view: the card stays on
        // the leads board.
        $this->assertSame(
            [$moved->id, $rejectedFirst->id],
            Opportunity::query()->forLeadsBoard($user)->get()->pluck('id')->all(),
        );
    }

    public function test_transition_from_rejected_lead_is_rejected(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();

        $rejected = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::Rejected,
            'position' => 0,
        ]);
        $untouched = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);

        $response = $this->actingAs($user)->patch(route('leads.transition', $rejected), [
            'cycle_status' => 'enriquecido',
            'position' => 0,
        ]);

        $response->assertInvalid(['cycle_status' => 'Lead qualificado ou reprovado não pode ser movido.']);

        // Nothing changed.
        $this->assertDatabaseHas('opportunities', [
            'id' => $rejected->id,
            'lead_status' => LeadCycleStatus::Rejected->value,
            'position' => 0,
        ]);
        $this->assertDatabaseHas('opportunities', [
            'id' => $untouched->id,
            'lead_status' => LeadCycleStatus::NotEnriched->value,
            'position' => 0,
        ]);
    }

    public function test_transition_from_qualified_lead_is_rejected(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();

        // A promoted lead already sits in the funnel (qualificado, new).
        $promoted = Opportunity::factory()->forContact($contact)->create([
            'stage' => OpportunityStage::New,
            'lead_status' => LeadCycleStatus::Qualified,
            'position' => 0,
        ]);

        $response = $this->actingAs($user)->patch(route('leads.transition', $promoted), [
            'cycle_status' => 'reprovado',
            'position' => 0,
        ]);

        $response->assertInvalid(['cycle_status' => 'Lead qualificado ou reprovado não pode ser movido.']);

        // Nothing changed: the lead stays promoted in the funnel.
        $this->assertDatabaseHas('opportunities', [
            'id' => $promoted->id,
            'lead_status' => LeadCycleStatus::Qualified->value,
            'stage' => OpportunityStage::New->value,
            'position' => 0,
        ]);
    }

    public function test_qualifying_a_lead_promotes_it_to_the_funnel_new_column(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();

        $lead = Opportunity::factory()->forContact($contact)->create([
            'stage' => OpportunityStage::New,
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);
        $leadBelow = Opportunity::factory()->forContact($contact)->create([
            'stage' => OpportunityStage::New,
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 1,
        ]);
        $funnelFirst = Opportunity::factory()->forContact($contact)->create([
            'stage' => OpportunityStage::New,
            'position' => 0,
        ]);
        $funnelSecond = Opportunity::factory()->forContact($contact)->create([
            'stage' => OpportunityStage::New,
            'position' => 1,
        ]);

        $this->actingAs($user)->patch(route('leads.transition', $lead), [
            'cycle_status' => 'qualificado',
            'position' => 0,
        ])->assertRedirect(route('leads.index'));

        // Promotion: qualificado + funnel "new" stage, appended at the END
        // of the Novo column (count of the user's stage-new opportunities,
        // same append expression as OpportunityService::create) with
        // closed_at untouched — qualifying is not a funnel terminal.
        $this->assertDatabaseHas('opportunities', [
            'id' => $lead->id,
            'lead_status' => LeadCycleStatus::Qualified->value,
            'stage' => OpportunityStage::New->value,
            'position' => 4,
            'closed_at' => null,
        ]);

        // Origin compaction: the lead below shifts up.
        $this->assertDatabaseHas('opportunities', ['id' => $leadBelow->id, 'position' => 0]);

        // The promoted lead is now a funnel card — appended last — and stays
        // visible on the leads board as a read-only qualificado record.
        $this->assertSame(
            [$funnelFirst->id, $funnelSecond->id, $lead->id],
            Opportunity::query()->forBoard($user)->get()->pluck('id')->all(),
        );
        $this->assertSame(
            [$leadBelow->id, $lead->id],
            Opportunity::query()->forLeadsBoard($user)->get()->pluck('id')->all(),
        );
    }

    public function test_user_cannot_transition_another_users_lead(): void
    {
        $user = $this->userWithCompletedConfig();
        $other = User::factory()->create();
        $otherContact = Contact::factory()->for($other)->create();
        $foreignLead = Opportunity::factory()->forContact($otherContact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);

        $this->actingAs($user)->patch(route('leads.transition', $foreignLead), [
            'cycle_status' => 'enriquecido',
            'position' => 0,
        ])->assertNotFound();

        $this->assertDatabaseHas('opportunities', [
            'id' => $foreignLead->id,
            'user_id' => $other->id,
            'lead_status' => LeadCycleStatus::NotEnriched->value,
            'position' => 0,
        ]);
    }

    public function test_transition_is_forbidden_without_agent_config(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $lead = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);

        $this->assertBlockedByAgentGate(fn () => $this->actingAs($user)->patch(route('leads.transition', $lead), [
            'cycle_status' => 'enriquecido',
            'position' => 0,
        ]));

        $this->assertDatabaseHas('opportunities', [
            'id' => $lead->id,
            'lead_status' => LeadCycleStatus::NotEnriched->value,
            'position' => 0,
        ]);
    }

    public function test_lead_props_expose_lead_status_and_is_potential(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();

        $plain = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'is_potential' => false,
            'position' => 0,
        ]);
        $potential = Opportunity::factory()->forContact($contact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'is_potential' => true,
            'position' => 1,
        ]);

        $this->actingAs($user)
            ->get(route('leads.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Leads/Index', false)
                ->has('leads', 2)
                ->where('leads.0.id', (string) $plain->id)
                ->where('leads.0.lead_status', 'nao_enriquecido')
                ->where('leads.0.is_potential', false)
                ->where('leads.1.id', (string) $potential->id)
                ->where('leads.1.is_potential', true));
    }
}
