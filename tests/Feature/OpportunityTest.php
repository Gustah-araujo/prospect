<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AgentConfig;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OpportunityTest extends TestCase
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

    public function test_funnel_screen_can_be_rendered(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('funnel.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                // Component file itself is delivered by T15; assert the name only.
                ->component('Funnel/Index', false));
    }

    public function test_unverified_user_is_redirected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get(route('funnel.index'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_user_can_create_opportunity(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();

        $response = $this->actingAs($user)->post(route('opportunities.store'), [
            'title' => 'Website institucional',
            'contact_id' => $contact->id,
            'value' => '1500.50',
        ]);

        $response->assertRedirect(route('funnel.index'))
            ->assertSessionHas('success', 'Oportunidade criada!');

        $this->assertDatabaseHas('opportunities', [
            'user_id' => $user->id,
            'contact_id' => $contact->id,
            'title' => 'Website institucional',
            'stage' => 'new',
            'position' => 0,
        ]);

        $opportunity = Opportunity::query()->firstOrFail();
        $this->assertSame('1500.50', (string) $opportunity->value);
        $this->assertNull($opportunity->closed_at);
    }

    public function test_create_validates_contact_ownership(): void
    {
        $user = $this->userWithCompletedConfig();
        $other = User::factory()->create();
        $foreignContact = Contact::factory()->for($other)->create();

        $response = $this->actingAs($user)->post(route('opportunities.store'), [
            'title' => 'Tentativa indevida',
            'contact_id' => $foreignContact->id,
        ]);

        $response->assertInvalid(['contact_id' => 'O contato informado não pertence a você.']);
        $this->assertDatabaseCount('opportunities', 0);
    }

    public function test_create_rejects_negative_value(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();

        $response = $this->actingAs($user)->post(route('opportunities.store'), [
            'title' => 'Valor inválido',
            'contact_id' => $contact->id,
            'value' => '-1',
        ]);

        $response->assertInvalid(['value' => 'O valor não pode ser negativo.']);
        $this->assertDatabaseCount('opportunities', 0);
    }

    public function test_user_can_move_opportunity_between_stages(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();
        $first = Opportunity::factory()->forContact($contact)->create([
            'stage' => 'new',
            'position' => 0,
        ]);
        $second = Opportunity::factory()->forContact($contact)->create([
            'stage' => 'new',
            'position' => 1,
        ]);

        $this->actingAs($user)->patch(route('opportunities.move', $first), [
            'stage' => 'contacted',
            'position' => 0,
        ])->assertRedirect(route('funnel.index'));

        $this->assertDatabaseHas('opportunities', [
            'id' => $first->id,
            'stage' => 'contacted',
            'position' => 0,
        ]);

        // A second card drops into the same column at position 0; the first
        // card must shift down to position 1.
        $this->actingAs($user)->patch(route('opportunities.move', $second), [
            'stage' => 'contacted',
            'position' => 0,
        ])->assertRedirect(route('funnel.index'));

        $this->assertDatabaseHas('opportunities', [
            'id' => $second->id,
            'stage' => 'contacted',
            'position' => 0,
        ]);
        $this->assertDatabaseHas('opportunities', [
            'id' => $first->id,
            'stage' => 'contacted',
            'position' => 1,
        ]);
    }

    public function test_moving_to_terminal_stage_sets_closed_at(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();
        $opportunity = Opportunity::factory()->forContact($contact)->create([
            'stage' => 'proposal',
            'position' => 0,
        ]);

        $this->actingAs($user)->patch(route('opportunities.move', $opportunity), [
            'stage' => 'won',
            'position' => 0,
        ])->assertRedirect(route('funnel.index'));

        $opportunity->refresh();
        $this->assertSame('won', $opportunity->stage->value);
        $this->assertNotNull($opportunity->closed_at);
    }

    public function test_terminal_stage_cannot_leave(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();
        $opportunity = Opportunity::factory()->forContact($contact)->create([
            'stage' => 'won',
            'position' => 0,
        ]);

        $response = $this->actingAs($user)->patch(route('opportunities.move', $opportunity), [
            'stage' => 'contacted',
            'position' => 0,
        ]);

        $response->assertInvalid(['stage' => 'Oportunidade fechada não pode retornar ao funil.']);

        $this->assertDatabaseHas('opportunities', [
            'id' => $opportunity->id,
            'stage' => 'won',
        ]);
    }

    public function test_user_cannot_move_other_users_opportunity(): void
    {
        $user = $this->userWithCompletedConfig();
        $other = User::factory()->create();
        $contact = Contact::factory()->for($other)->create();
        $opportunity = Opportunity::factory()->forContact($contact)->create([
            'stage' => 'new',
            'position' => 0,
        ]);

        $this->actingAs($user)->patch(route('opportunities.move', $opportunity), [
            'stage' => 'contacted',
            'position' => 0,
        ])->assertNotFound();

        $this->assertDatabaseHas('opportunities', [
            'id' => $opportunity->id,
            'stage' => 'new',
        ]);
    }

    public function test_user_cannot_update_or_delete_other_users_opportunity(): void
    {
        $user = $this->userWithCompletedConfig();
        $other = User::factory()->create();
        $ownContact = Contact::factory()->for($user)->create();
        $foreignContact = Contact::factory()->for($other)->create();
        $opportunity = Opportunity::factory()->forContact($foreignContact)->create([
            'title' => 'Nome Original',
        ]);

        // Own contact_id so field validation passes and the 404 comes from the
        // scoped ownership lookup of the opportunity itself.
        $update = $this->actingAs($user)->put(
            route('opportunities.update', $opportunity),
            ['title' => 'Tentativa', 'contact_id' => $ownContact->id],
        );
        $update->assertNotFound();

        $delete = $this->actingAs($user)->delete(route('opportunities.destroy', $opportunity));
        $delete->assertNotFound();

        $this->assertDatabaseHas('opportunities', ['id' => $opportunity->id, 'title' => 'Nome Original']);
        $this->assertNotSoftDeleted('opportunities', ['id' => $opportunity->id]);
    }

    public function test_board_returns_opportunities_ordered_with_nested_contact(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $contact = Contact::factory()->for($user)->create(['name' => 'Ana Ativa']);
        $deletedContact = Contact::factory()->for($user)->create(['name' => 'Bruno Removido']);
        $deletedContact->delete();

        $won = Opportunity::factory()->forContact($contact)->create([
            'title' => 'Card Ganho',
            'stage' => 'won',
            'position' => 0,
        ]);
        $newSecond = Opportunity::factory()->forContact($contact)->create([
            'title' => 'Card Novo 1',
            'stage' => 'new',
            'position' => 1,
        ]);
        $newFirst = Opportunity::factory()->forContact($deletedContact)->create([
            'title' => 'Card Novo 0',
            'stage' => 'new',
            'position' => 0,
        ]);
        $foreignContact = Contact::factory()->for($other)->create();
        Opportunity::factory()->forContact($foreignContact)->create([
            'title' => 'Card Alheio',
        ]);

        $this->actingAs($user)
            ->get(route('funnel.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Funnel/Index', false)
                ->has('opportunities', 3)
                ->where('opportunities.0.id', (string) $newFirst->id)
                ->where('opportunities.0.contact.name', 'Bruno Removido')
                ->where('opportunities.1.id', (string) $newSecond->id)
                ->where('opportunities.1.contact.name', 'Ana Ativa')
                ->where('opportunities.2.id', (string) $won->id)
                ->where('opportunities.2.stage', 'won')
                ->has('opportunities.0.created_at')
                ->missing('opportunities.0.contact_id'));
    }

    public function test_user_can_update_opportunity(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();
        $replacement = Contact::factory()->for($user)->create(['name' => 'Novo Contato']);
        $opportunity = Opportunity::factory()->forContact($contact)->create([
            'title' => 'Título Antigo',
            'value' => '100.00',
        ]);

        $response = $this->actingAs($user)->put(route('opportunities.update', $opportunity), [
            'title' => 'Título Novo',
            'contact_id' => $replacement->id,
            'value' => '2500.00',
        ]);

        $response->assertRedirect(route('funnel.index'))
            ->assertSessionHas('success', 'Oportunidade atualizada!');

        $this->assertDatabaseHas('opportunities', [
            'id' => $opportunity->id,
            'title' => 'Título Novo',
            'contact_id' => $replacement->id,
        ]);
    }

    public function test_user_can_delete_opportunity(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();
        $opportunity = Opportunity::factory()->forContact($contact)->create();

        $response = $this->actingAs($user)->delete(route('opportunities.destroy', $opportunity));

        $response->assertRedirect(route('funnel.index'))
            ->assertSessionHas('success', 'Oportunidade excluída!');

        $this->assertSoftDeleted('opportunities', ['id' => $opportunity->id]);
    }
}
