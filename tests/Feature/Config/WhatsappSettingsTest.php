<?php

declare(strict_types=1);

namespace Tests\Feature\Config;

use App\Enums\WhatsappNumberStatus;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Services\EvolutionClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Seção WhatsApp da tela de configurações: cadastro do número, QR code do
 * número pendente e sincronização do estado com a Evolution API.
 */
class WhatsappSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // E2E/determinístico: sem HTTP real para a Evolution.
        config(['services.evolution.fake' => true]);
    }

    public function test_settings_page_renders_the_whatsapp_section(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('agent-config.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Agent')
                ->where('whatsapp_numbers', [])
                ->where('whatsapp_qr', null));
    }

    public function test_user_can_add_a_number_and_see_the_qr_code(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('whatsapp-numbers.store'), ['label' => 'WhatsApp pessoal'])
            ->assertRedirect(route('agent-config.edit'))
            ->assertSessionHas('success');

        $number = WhatsappNumber::where('user_id', $user->id)->sole();
        $this->assertSame('WhatsApp pessoal', $number->label);
        $this->assertSame(WhatsappNumberStatus::Connecting, $number->status);
        $this->assertStringStartsWith('prospect-', $number->instance_name);

        $this->actingAs($user)
            ->get(route('agent-config.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Agent')
                ->where('whatsapp_qr.number_id', $number->id)
                ->where('whatsapp_qr.label', 'WhatsApp pessoal')
                ->where('whatsapp_numbers.0.status', 'connecting'));
    }

    public function test_add_requires_a_label(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('whatsapp-numbers.store'), ['label' => ''])
            ->assertInvalid(['label' => 'O campo nome do número é obrigatório.']);

        $this->assertDatabaseCount('whatsapp_numbers', 0);
    }

    public function test_connected_state_is_synced_with_the_number(): void
    {
        $user = User::factory()->create();
        $number = WhatsappNumber::factory()->forUser($user)->create();

        EvolutionClient::fakeSetState($number->instance_name, 'open');

        $this->actingAs($user)
            ->get(route('agent-config.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Agent')
                ->where('whatsapp_qr', null)
                ->where('whatsapp_numbers.0.status', 'connected')
                ->where('whatsapp_numbers.0.remote_number', '5547992071071'));

        $number->refresh();
        $this->assertSame(WhatsappNumberStatus::Connected, $number->status);
        $this->assertSame('5547992071071', $number->remote_number);
        $this->assertNotNull($number->connected_at);
    }

    public function test_disconnected_state_is_synced(): void
    {
        $user = User::factory()->create();
        $number = WhatsappNumber::factory()->connected()->forUser($user)->create();

        EvolutionClient::fakeSetState($number->instance_name, 'close');

        $this->actingAs($user)
            ->get(route('agent-config.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Agent')
                ->where('whatsapp_numbers.0.status', 'disconnected'));

        $this->assertSame(WhatsappNumberStatus::Disconnected, $number->refresh()->status);
    }

    public function test_owner_can_remove_a_number(): void
    {
        $user = User::factory()->create();
        $number = WhatsappNumber::factory()->forUser($user)->create();

        $this->actingAs($user)
            ->delete(route('whatsapp-numbers.destroy', $number))
            ->assertRedirect(route('agent-config.edit'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('whatsapp_numbers', ['id' => $number->id]);
    }

    public function test_other_users_number_is_not_found(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $number = WhatsappNumber::factory()->forUser($other)->create();

        $this->actingAs($user)
            ->delete(route('whatsapp-numbers.destroy', $number))
            ->assertNotFound();

        $this->assertDatabaseHas('whatsapp_numbers', ['id' => $number->id]);
    }

    public function test_evolution_outage_does_not_break_the_settings_page(): void
    {
        config(['services.evolution.fake' => false]);
        Http::fake(['*' => Http::response(['message' => 'indisponível'], 503)]);

        $user = User::factory()->create();
        WhatsappNumber::factory()->forUser($user)->create();

        $this->actingAs($user)
            ->get(route('agent-config.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Settings/Agent')
                ->where('whatsapp_qr', null));
    }
}
