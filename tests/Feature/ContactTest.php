<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AgentConfig;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ContactTest extends TestCase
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

    public function test_contacts_screen_can_be_rendered(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('contacts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                // Component file itself is delivered by T13; assert the name only.
                ->component('Contacts/Index', false));
    }

    public function test_unverified_user_is_redirected(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)
            ->get(route('contacts.index'))
            ->assertRedirect(route('verification.notice'));
    }

    public function test_user_can_create_contact(): void
    {
        $user = $this->userWithCompletedConfig();

        $response = $this->actingAs($user)->post(route('contacts.store'), [
            'name' => 'Maria Souza',
            'email' => 'maria@example.com',
            'phone' => '+55 11 99999-0000',
            'company' => 'Acme Ltda',
            'notes' => 'Lead vindo do Instagram.',
        ]);

        $response->assertRedirect(route('contacts.index'))
            ->assertSessionHas('success', 'Contato criado!');

        $this->assertDatabaseHas('contacts', [
            'user_id' => $user->id,
            'name' => 'Maria Souza',
            'email' => 'maria@example.com',
            'phone' => '+55 11 99999-0000',
            'company' => 'Acme Ltda',
            'notes' => 'Lead vindo do Instagram.',
        ]);
    }

    public function test_create_validation_fails(): void
    {
        $user = $this->userWithCompletedConfig();

        $response = $this->actingAs($user)->post(route('contacts.store'), [
            'email' => 'maria@example.com',
        ]);

        $response->assertInvalid(['name' => 'O campo nome é obrigatório.']);
        $this->assertDatabaseCount('contacts', 0);
    }

    public function test_user_can_list_their_contacts(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $oldest = Contact::factory()->for($user)->create(['created_at' => now()->subDays(2)]);
        Contact::factory()->for($user)->create(['created_at' => now()->subDay()]);
        $newest = Contact::factory()->for($user)->create(['created_at' => now()]);
        Contact::factory()->for($other)->count(2)->create();

        $this->actingAs($user)
            ->get(route('contacts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contacts/Index', false)
                ->has('contacts.data', 3)
                ->where('contacts.data.0.id', (string) $newest->id)
                ->where('contacts.data.2.id', (string) $oldest->id)
                ->has('contacts.data.0.name')
                ->has('contacts.data.0.email')
                ->has('contacts.data.0.phone')
                ->has('contacts.data.0.company')
                ->has('contacts.data.0.notes')
                ->has('contacts.data.0.created_at')
                ->has('contacts.data.0.updated_at')
                ->missing('contacts.data.0.user_id'));
    }

    public function test_search_filters_contacts(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        Contact::factory()->for($user)->create(['name' => 'Alice Alfa', 'email' => 'alice@contato.com']);
        Contact::factory()->for($user)->create(['name' => 'Bob Bravo', 'email' => 'bob@bravo.com']);
        Contact::factory()->for($other)->create(['name' => 'Alice Outra']);

        // By name (case-insensitive).
        $this->actingAs($user)
            ->get(route('contacts.index', ['search' => 'alice']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Contacts/Index', false)
                ->has('contacts.data', 1)
                ->where('contacts.data.0.name', 'Alice Alfa')
                ->where('search', 'alice'));

        // By e-mail (partial, case-insensitive) — never leaks other users' matches.
        $this->actingAs($user)
            ->get(route('contacts.index', ['search' => 'BOB@BRAVO']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('contacts.data', 1)
                ->where('contacts.data.0.email', 'bob@bravo.com'));
    }

    public function test_user_can_update_contact(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create(['name' => 'Nome Antigo']);

        $response = $this->actingAs($user)->put(
            route('contacts.update', $contact),
            ['name' => 'Nome Novo', 'email' => 'novo@example.com'],
        );

        $response->assertRedirect(route('contacts.index'))
            ->assertSessionHas('success', 'Contato atualizado!');

        $this->assertDatabaseHas('contacts', [
            'id' => $contact->id,
            'name' => 'Nome Novo',
            'email' => 'novo@example.com',
        ]);
    }

    public function test_user_can_delete_contact(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();

        $response = $this->actingAs($user)->delete(route('contacts.destroy', $contact));

        $response->assertRedirect(route('contacts.index'))
            ->assertSessionHas('success', 'Contato excluído!');

        $this->assertSoftDeleted('contacts', ['id' => $contact->id]);
    }

    public function test_user_cannot_access_other_users_contact(): void
    {
        $user = $this->userWithCompletedConfig();
        $other = User::factory()->create();
        $contact = Contact::factory()->for($other)->create(['name' => 'Nome Original']);

        $update = $this->actingAs($user)->put(
            route('contacts.update', $contact),
            ['name' => 'Tentativa'],
        );
        $update->assertNotFound();

        $delete = $this->actingAs($user)->delete(route('contacts.destroy', $contact));
        $delete->assertNotFound();

        $this->assertDatabaseHas('contacts', ['id' => $contact->id, 'name' => 'Nome Original']);
        $this->assertNotSoftDeleted('contacts', ['id' => $contact->id]);
    }
}
