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
use Tests\TestCase;

/**
 * LEAD-01: a contact can be born as a lead (create checkbox, default
 * checked in the UI) or be handed to the agents later (edit checkbox) —
 * with no duplicates and no destruction when the flag is unchecked.
 */
class LeadCreationTest extends TestCase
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

    public function test_create_with_send_to_agents_borns_contact_and_lead(): void
    {
        $user = $this->userWithCompletedConfig();

        $response = $this->actingAs($user)->post(route('contacts.store'), [
            'name' => 'Rita Rocha',
            'email' => 'rita@example.com',
            'send_to_agents' => true,
        ]);

        $response->assertRedirect(route('contacts.index'));

        $contact = Contact::query()->where('user_id', $user->id)->firstOrFail();

        // One lead born from the contact: the title is the contact name,
        // it starts pre-qualification in "new" at the end of the column.
        $this->assertDatabaseHas('opportunities', [
            'user_id' => $user->id,
            'contact_id' => $contact->id,
            'title' => 'Rita Rocha',
            'stage' => OpportunityStage::New->value,
            'lead_status' => LeadCycleStatus::NotEnriched->value,
            'position' => 0,
            'is_potential' => false,
        ]);
        $this->assertDatabaseCount('opportunities', 1);

        // Pre-qualification leads stay out of the funnel board...
        $this->assertSame(
            [],
            Opportunity::query()->forBoard($user)->get()->pluck('id')->all(),
        );

        // ...and show up in the leads board, owned by the user.
        $leads = Opportunity::query()->forLeadsBoard($user)->get();
        $this->assertSame(1, $leads->count());
        $this->assertSame('Rita Rocha', $leads->first()->title);
    }

    public function test_create_without_send_to_agents_creates_contact_only(): void
    {
        $user = $this->userWithCompletedConfig();

        $response = $this->actingAs($user)->post(route('contacts.store'), [
            'name' => 'Sérgio Silva',
        ]);

        $response->assertRedirect(route('contacts.index'));

        $this->assertDatabaseHas('contacts', [
            'user_id' => $user->id,
            'name' => 'Sérgio Silva',
        ]);
        $this->assertDatabaseCount('opportunities', 0);
    }

    public function test_edit_with_send_to_agents_creates_lead_appended_to_the_column(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create(['name' => 'Tânia Teixeira']);

        // Two leads already queued for the agents.
        $queuedContact = Contact::factory()->for($user)->create();
        Opportunity::factory()->forContact($queuedContact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);
        Opportunity::factory()->forContact($queuedContact)->create([
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 1,
        ]);

        $response = $this->actingAs($user)->put(
            route('contacts.update', $contact),
            ['name' => 'Tânia Teixeira', 'send_to_agents' => true],
        );

        $response->assertRedirect(route('contacts.index'));

        // The new lead is appended at the END of the user's
        // nao_enriquecido column (count existing), titled after the contact.
        $this->assertDatabaseHas('opportunities', [
            'user_id' => $user->id,
            'contact_id' => $contact->id,
            'title' => 'Tânia Teixeira',
            'stage' => OpportunityStage::New->value,
            'lead_status' => LeadCycleStatus::NotEnriched->value,
            'position' => 2,
        ]);
    }

    public function test_edit_with_send_to_agents_does_not_duplicate_an_active_lead(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create(['name' => 'Lead Original']);

        // The contact already has an active (non-terminal) lead.
        Opportunity::factory()->forContact($contact)->create([
            'title' => 'Lead Original',
            'stage' => OpportunityStage::New,
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);

        $response = $this->actingAs($user)->put(
            route('contacts.update', $contact),
            ['name' => 'Nome Editado', 'send_to_agents' => true],
        );

        $response->assertRedirect(route('contacts.index'));

        // Count stable: one lead, the original one.
        $this->assertDatabaseCount('opportunities', 1);
        $this->assertDatabaseHas('opportunities', [
            'contact_id' => $contact->id,
            'title' => 'Lead Original',
            'position' => 0,
        ]);
        $this->assertDatabaseMissing('opportunities', [
            'contact_id' => $contact->id,
            'title' => 'Nome Editado',
        ]);
    }

    public function test_edit_unchecking_does_not_destroy_an_active_lead(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();

        Opportunity::factory()->forContact($contact)->create([
            'title' => $contact->name,
            'stage' => OpportunityStage::New,
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);

        // Checkbox explicitly unchecked...
        $this->actingAs($user)->put(
            route('contacts.update', $contact),
            ['name' => 'Nome Editado', 'send_to_agents' => false],
        )->assertRedirect(route('contacts.index'));

        $this->assertDatabaseCount('opportunities', 1);
        $this->assertNotSoftDeleted('opportunities', ['contact_id' => $contact->id]);

        // ...and the flag absent entirely — neither path destroys the lead.
        $this->actingAs($user)->put(
            route('contacts.update', $contact),
            ['name' => 'Nome Editado 2'],
        )->assertRedirect(route('contacts.index'));

        $this->assertDatabaseCount('opportunities', 1);
        $this->assertNotSoftDeleted('opportunities', ['contact_id' => $contact->id]);
    }

    public function test_contact_without_an_active_lead_reports_the_flag_via_the_resource(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();

        $this->assertFalse($contact->hasActiveLead());

        // A terminal (reprovado) lead is not an active one.
        Opportunity::factory()->forContact($contact)->create([
            'title' => $contact->name,
            'lead_status' => LeadCycleStatus::Rejected,
        ]);

        $this->assertFalse($contact->hasActiveLead());

        Opportunity::factory()->forContact($contact)->create([
            'title' => $contact->name,
            'lead_status' => LeadCycleStatus::Enriched,
        ]);

        $this->assertTrue($contact->hasActiveLead());
    }

    public function test_user_cannot_create_leads_for_another_users_contact(): void
    {
        $user = $this->userWithCompletedConfig();
        $other = User::factory()->create();
        $otherContact = Contact::factory()->for($other)->create(['name' => 'Nome Original']);

        $update = $this->actingAs($user)->put(
            route('contacts.update', $otherContact),
            ['name' => 'Tentativa', 'send_to_agents' => true],
        );
        $update->assertNotFound();

        $this->assertDatabaseCount('opportunities', 0);
        $this->assertDatabaseHas('contacts', [
            'id' => $otherContact->id,
            'name' => 'Nome Original',
        ]);
    }
}
