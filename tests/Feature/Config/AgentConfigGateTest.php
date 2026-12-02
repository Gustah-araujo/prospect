<?php

declare(strict_types=1);

namespace Tests\Feature\Config;

use App\Models\AgentConfig;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\AgentConfigService;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * CONF-03 read-only gate: with a pending agent config every business
 * mutation is blocked with 403 (pt-BR message) while GET pages still render
 * and receive the CONF-02 shared props.
 */
class AgentConfigGateTest extends TestCase
{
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

    private function userWithCompletedConfig(): User
    {
        $user = User::factory()->create();

        AgentConfig::factory()->completed()->forUser($user)->create();

        return $user;
    }

    // ------------------------------------------------------------------
    // Gate: 403 on every mutation route while the config is pending.
    // ------------------------------------------------------------------

    public function test_contact_store_is_forbidden_without_agent_config(): void
    {
        $user = User::factory()->create();

        $this->assertBlockedByAgentGate(fn () => $this->actingAs($user)->post(route('contacts.store'), [
            'name' => 'Maria Souza',
            'email' => 'maria@example.com',
        ]));

        $this->assertDatabaseCount('contacts', 0);
    }

    public function test_contact_update_is_forbidden_without_agent_config(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create(['name' => 'Nome Original']);

        $this->assertBlockedByAgentGate(fn () => $this->actingAs($user)->put(
            route('contacts.update', $contact),
            ['name' => 'Nome Novo', 'email' => 'novo@example.com'],
        ));

        $this->assertDatabaseHas('contacts', ['id' => $contact->id, 'name' => 'Nome Original']);
    }

    public function test_contact_destroy_is_forbidden_without_agent_config(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();

        $this->assertBlockedByAgentGate(
            fn () => $this->actingAs($user)->delete(route('contacts.destroy', $contact)),
        );

        $this->assertNotSoftDeleted('contacts', ['id' => $contact->id]);
    }

    public function test_opportunity_store_is_forbidden_without_agent_config(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();

        $this->assertBlockedByAgentGate(fn () => $this->actingAs($user)->post(route('opportunities.store'), [
            'title' => 'Website institucional',
            'contact_id' => $contact->id,
        ]));

        $this->assertDatabaseCount('opportunities', 0);
    }

    public function test_opportunity_move_is_forbidden_without_agent_config(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $opportunity = Opportunity::factory()->forContact($contact)->create([
            'stage' => 'new',
            'position' => 0,
        ]);

        $this->assertBlockedByAgentGate(fn () => $this->actingAs($user)->patch(route('opportunities.move', $opportunity), [
            'stage' => 'contacted',
            'position' => 0,
        ]));

        $this->assertDatabaseHas('opportunities', [
            'id' => $opportunity->id,
            'stage' => 'new',
            'position' => 0,
        ]);
    }

    public function test_opportunity_update_is_forbidden_without_agent_config(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $opportunity = Opportunity::factory()->forContact($contact)->create(['title' => 'Título Original']);

        $this->assertBlockedByAgentGate(fn () => $this->actingAs($user)->put(route('opportunities.update', $opportunity), [
            'title' => 'Título Novo',
            'contact_id' => $contact->id,
        ]));

        $this->assertDatabaseHas('opportunities', ['id' => $opportunity->id, 'title' => 'Título Original']);
    }

    public function test_opportunity_destroy_is_forbidden_without_agent_config(): void
    {
        $user = User::factory()->create();
        $contact = Contact::factory()->for($user)->create();
        $opportunity = Opportunity::factory()->forContact($contact)->create();

        $this->assertBlockedByAgentGate(
            fn () => $this->actingAs($user)->delete(route('opportunities.destroy', $opportunity)),
        );

        $this->assertNotSoftDeleted('opportunities', ['id' => $opportunity->id]);
    }

    public function test_mutations_are_still_forbidden_with_an_incomplete_agent_config(): void
    {
        $user = User::factory()->create();

        // Config row exists, but the onboarding identity is empty and the
        // completion timestamp was never set.
        AgentConfig::factory()->forUser($user)->create();

        $this->assertBlockedByAgentGate(fn () => $this->actingAs($user)->post(route('contacts.store'), [
            'name' => 'Maria Souza',
            'email' => 'maria@example.com',
        ]));

        $this->assertDatabaseCount('contacts', 0);
    }

    public function test_mutations_are_allowed_with_completed_agent_config(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();
        $opportunity = Opportunity::factory()->forContact($contact)->create([
            'stage' => 'new',
            'position' => 0,
        ]);

        $this->actingAs($user)->post(route('contacts.store'), [
            'name' => 'Maria Souza',
            'email' => 'maria@example.com',
        ])->assertRedirect(route('contacts.index'));

        $this->actingAs($user)->patch(route('opportunities.move', $opportunity), [
            'stage' => 'contacted',
            'position' => 0,
        ])->assertRedirect(route('funnel.index'));

        $this->assertDatabaseHas('contacts', ['user_id' => $user->id, 'name' => 'Maria Souza']);
        $this->assertDatabaseHas('opportunities', ['id' => $opportunity->id, 'stage' => 'contacted']);
    }

    // ------------------------------------------------------------------
    // CONF-02 shared props.
    // ------------------------------------------------------------------

    public function test_shared_props_expose_pending_agent_config(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('contacts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('agent_config.complete', false)
                ->where('unread_notifications_count', 0));
    }

    public function test_shared_props_expose_completed_agent_config_and_unread_notifications(): void
    {
        $user = $this->userWithCompletedConfig();

        $notification = new class extends BaseNotification
        {
            /** @return list<string> */
            public function via(object $notifiable): array
            {
                return ['database'];
            }

            /** @return array<string, string> */
            public function toArray(object $notifiable): array
            {
                return ['message' => 'Lead qualificado no funil.'];
            }
        };

        Notification::send($user, $notification);
        Notification::send($user, $notification);

        $this->actingAs($user)
            ->get(route('contacts.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('agent_config.complete', true)
                ->where('unread_notifications_count', 2));
    }

    // ------------------------------------------------------------------
    // Service: completeness is monotonic; onboarding merge rules.
    // ------------------------------------------------------------------

    public function test_update_manually_completes_a_pending_config(): void
    {
        $user = User::factory()->create();

        $config = AgentConfigService::updateManually($user, [
            'service_description' => 'Criação de sites institucionais.',
            'niches' => 'Clínicas e restaurantes.',
            'tone_summary' => 'Consultivo e direto.',
        ]);

        $this->assertTrue(AgentConfigService::isComplete($user));
        $this->assertNotNull($config->config_completed_at);
        $this->assertSame('Criação de sites institucionais.', $config->service_description);
    }

    public function test_update_manually_never_reopens_a_completed_config(): void
    {
        $user = User::factory()->create();
        $completedAt = now()->subDay();

        AgentConfig::factory()->completed()->forUser($user)->create([
            'config_completed_at' => $completedAt,
        ]);

        $config = AgentConfigService::updateManually($user, [
            'service_description' => 'Nova descrição',
            'niches' => 'Novos nichos',
            'tone_summary' => 'Novo tom',
        ]);

        $config->refresh();

        $this->assertTrue(AgentConfigService::isComplete($user));
        $this->assertSame(
            $completedAt->format('Y-m-d H:i:s'),
            $config->config_completed_at?->format('Y-m-d H:i:s'),
        );
        $this->assertSame('Nova descrição', $config->service_description);
    }

    public function test_apply_onboarding_data_completes_only_with_all_mandatory_fields(): void
    {
        $user = User::factory()->create();

        // Partial data (one of three mandatory fields): stays pending.
        $config = AgentConfigService::applyOnboardingData($user, [
            'service_description' => 'Criação de sites institucionais.',
        ]);

        $this->assertFalse(AgentConfigService::isComplete($user));
        $this->assertNull($config->config_completed_at);

        // The remaining mandatory fields complete the config — previously
        // applied data is preserved (merge, not replace).
        $config = AgentConfigService::applyOnboardingData($user, [
            'niches' => 'Clínicas e restaurantes.',
            'tone_summary' => 'Consultivo e direto.',
        ]);

        $this->assertTrue(AgentConfigService::isComplete($user));
        $this->assertNotNull($config->config_completed_at);
        $this->assertSame('Criação de sites institucionais.', $config->service_description);
        $this->assertSame('Clínicas e restaurantes.', $config->niches);
    }

    public function test_record_style_example_appends_to_the_config(): void
    {
        $user = User::factory()->create();

        // Creates the config row when absent.
        AgentConfigService::recordStyleExample($user, 'Primeiro contato frio', 'Olá Maria, tudo bem?');

        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame('Primeiro contato frio', $config->style_examples[0]['scenario']);
        $this->assertSame('Olá Maria, tudo bem?', $config->style_examples[0]['response']);
        $this->assertTrue(Str::isUuid($config->style_examples[0]['id']));

        // A second example appends; the first one is kept.
        AgentConfigService::recordStyleExample($user, 'Follow-up de proposta', 'Fechamos nesta semana?');

        $examples = $config->refresh()->style_examples;

        $this->assertCount(2, $examples);
        $this->assertSame('Primeiro contato frio', $examples[0]['scenario']);
        $this->assertSame('Olá Maria, tudo bem?', $examples[0]['response']);
        $this->assertSame('Follow-up de proposta', $examples[1]['scenario']);
        $this->assertSame('Fechamos nesta semana?', $examples[1]['response']);
        $this->assertTrue(Str::isUuid($examples[0]['id']));
        $this->assertTrue(Str::isUuid($examples[1]['id']));
        $this->assertNotSame($examples[0]['id'], $examples[1]['id']);
    }

    /**
     * Rows recorded before the per-example id existed keep their
     * scenario/response untouched — the NEXT write backfills the
     * missing id (write-side normalization only; reads never mutate
     * what is stored).
     */
    public function test_record_style_example_backfills_ids_on_legacy_rows(): void
    {
        $user = User::factory()->create();

        // A legacy row: scenario + response, no id.
        AgentConfig::factory()->forUser($user)->create([
            'style_examples' => [
                ['scenario' => 'Primeiro contato frio', 'response' => 'Olá Maria, tudo bem?'],
            ],
        ]);

        AgentConfigService::recordStyleExample($user, 'Follow-up de proposta', 'Fechamos nesta semana?');

        $examples = AgentConfig::query()->where('user_id', $user->id)->firstOrFail()->style_examples;

        $this->assertCount(2, $examples);
        $this->assertSame('Primeiro contato frio', $examples[0]['scenario']);
        $this->assertSame('Olá Maria, tudo bem?', $examples[0]['response']);
        $this->assertTrue(Str::isUuid($examples[0]['id']));
        $this->assertTrue(Str::isUuid($examples[1]['id']));
        $this->assertNotSame($examples[0]['id'], $examples[1]['id']);
    }

    /**
     * Scope rule of the three-example requirement: it lives ONLY in
     * the CompleteOnboarding tool gate. The CONF-03 lock predicate
     * (isComplete) keeps requiring just the three identity fields — a
     * config completed with fewer examples STAYS complete, so a future
     * conversational example deletion can never re-lock the app in
     * read-only.
     */
    public function test_completion_gate_ignores_style_examples(): void
    {
        $user = User::factory()->create();

        $config = AgentConfig::factory()->completed()->forUser($user)->create([
            'style_examples' => [
                ['scenario' => 'Lead pedindo preço', 'response' => 'Resposta no tom consultivo.'],
                ['scenario' => 'Lead com pressa', 'response' => 'Resposta rápida e direta.'],
            ],
        ]);

        // Fewer than three examples does NOT un-complete the config.
        $this->assertTrue(AgentConfigService::isComplete($user));
        $this->assertNotNull($config->config_completed_at);
    }
}
