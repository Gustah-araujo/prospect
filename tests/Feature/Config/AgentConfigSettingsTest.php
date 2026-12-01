<?php

declare(strict_types=1);

namespace Tests\Feature\Config;

use App\Models\AgentConfig;
use App\Models\User;
use App\Services\AgentConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Settings page + manual save (CONF-01): the settings screen stays
 * editable while the config is pending — it IS the manual unlock path
 * for the CONF-03 read-only gate, so it must never be 403-ed by it.
 */
class AgentConfigSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function userWithCompletedConfig(): User
    {
        $user = User::factory()->create();

        AgentConfig::factory()->completed()->forUser($user)->create();

        return $user;
    }

    public function test_settings_screen_can_be_rendered(): void
    {
        $user = $this->userWithCompletedConfig();

        $this->actingAs($user)
            ->get(route('agent-config.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Agent')
                ->where('config.service_description', 'Criação de sites institucionais para pequenos negócios.')
                ->where('config.niches', 'Clínicas, restaurantes e escritórios de advocacia.')
                ->where('config.tone_summary', 'Consultivo, direto e sem jargão técnico.')
                ->where('config.style_examples', []));
    }

    public function test_pending_user_can_open_the_settings_page(): void
    {
        $user = User::factory()->create();

        // The settings page is the manual unlock path (CONF-03.5): no
        // 403 from the agent-config gate — an empty resource is delivered.
        $this->actingAs($user)
            ->get(route('agent-config.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Agent')
                ->where('config.service_description', null)
                ->where('config.niches', null)
                ->where('config.tone_summary', null)
                ->where('config.style_examples', [])
                ->where('config.config_completed_at', null)
                ->where('agent_config.complete', false));
    }

    public function test_manual_save_persists_the_fields_and_completes_the_config(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('agent-config.update'), [
                'service_description' => 'Criação de sites institucionais.',
                'niches' => 'Clínicas e restaurantes.',
                'tone_summary' => 'Consultivo e direto.',
            ])
            ->assertRedirect(route('agent-config.edit'))
            ->assertSessionHas('success', 'Configurações salvas!');

        $this->assertTrue(AgentConfigService::isComplete($user));

        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertNotNull($config->config_completed_at);
        $this->assertSame('Criação de sites institucionais.', $config->service_description);
        $this->assertSame('Clínicas e restaurantes.', $config->niches);
        $this->assertSame('Consultivo e direto.', $config->tone_summary);
    }

    public function test_manual_save_requires_all_three_fields(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('agent-config.update'), [
                'niches' => 'Clínicas e restaurantes.',
                'tone_summary' => 'Consultivo e direto.',
            ])
            ->assertInvalid(['service_description' => 'O campo descrição do serviço é obrigatório.']);

        // Nothing persisted — the config stays pending.
        $this->assertDatabaseCount('agent_configs', 0);
        $this->assertFalse(AgentConfigService::isComplete($user));
    }

    public function test_manual_save_on_a_completed_config_keeps_it_complete(): void
    {
        $user = User::factory()->create();
        $completedAt = now()->subDay();

        AgentConfig::factory()->completed()->forUser($user)->create([
            'config_completed_at' => $completedAt,
        ]);

        $this->actingAs($user)
            ->put(route('agent-config.update'), [
                'service_description' => 'Nova descrição do serviço.',
                'niches' => 'Novos nichos.',
                'tone_summary' => 'Novo tom.',
            ])
            ->assertRedirect(route('agent-config.edit'))
            ->assertSessionHas('success', 'Configurações salvas!');

        // Monotonic (CONF-02.3): the original completion timestamp
        // survives the update while the fields are replaced.
        $this->assertDatabaseHas('agent_configs', [
            'user_id' => $user->id,
            'service_description' => 'Nova descrição do serviço.',
            'config_completed_at' => $completedAt->format('Y-m-d H:i:s'),
        ]);
    }

    public function test_shared_agent_config_prop_flips_to_complete_after_the_manual_save(): void
    {
        $user = User::factory()->create();

        // Before: the UI sees the pending state through the shared prop.
        $this->actingAs($user)
            ->get(route('funnel.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('agent_config.complete', false));

        $this->actingAs($user)
            ->put(route('agent-config.update'), [
                'service_description' => 'Criação de sites institucionais.',
                'niches' => 'Clínicas e restaurantes.',
                'tone_summary' => 'Consultivo e direto.',
            ])
            ->assertRedirect(route('agent-config.edit'));

        // After a follow-up GET the shared prop reports the config as
        // complete — the pending alert (CONF-02) disappears.
        $this->actingAs($user)
            ->get(route('funnel.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('agent_config.complete', true));
    }
}
