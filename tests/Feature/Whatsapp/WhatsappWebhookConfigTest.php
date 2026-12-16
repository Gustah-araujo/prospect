<?php

declare(strict_types=1);

namespace Tests\Feature\Whatsapp;

use App\Enums\WhatsappNumberStatus;
use App\Models\User;
use App\Models\WhatsappNumber;
use App\Services\EvolutionClient;
use App\Services\WhatsappNumberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * WA-08: o webhook de entrada é configurado na Evolution ao criar o número
 * (best-effort) e pode ser reconfigurado em massa pelo comando artisan.
 */
class WhatsappWebhookConfigTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // E2E/determinístico: sem HTTP real para a Evolution.
        config(['services.evolution.fake' => true]);

        EvolutionClient::fakeReset();
    }

    public function test_create_configures_the_webhook_when_url_and_token_are_set(): void
    {
        config([
            'whatsapp.webhook_url' => 'https://prospect.test/webhooks/evolution',
            'whatsapp.webhook_token' => 'segredo',
        ]);

        $user = User::factory()->create();

        $number = WhatsappNumberService::create($user, 'WhatsApp pessoal');

        $this->assertSame(WhatsappNumberStatus::Connecting, $number->status);
        $this->assertSame([
            'url' => 'https://prospect.test/webhooks/evolution',
            'enabled' => true,
            'events' => ['messages.upsert'],
            'headers' => ['X-Webhook-Token' => 'segredo'],
        ], EvolutionClient::fakeWebhook($number->instance_name)['webhook']);
    }

    public function test_create_without_webhook_url_still_creates_the_number(): void
    {
        config(['whatsapp.webhook_url' => null]);

        $user = User::factory()->create();

        $number = WhatsappNumberService::create($user, 'WhatsApp pessoal');

        $this->assertDatabaseHas('whatsapp_numbers', ['id' => $number->id]);
        $this->assertNull(EvolutionClient::fakeWebhook($number->instance_name));
    }

    public function test_webhook_failure_does_not_break_number_creation(): void
    {
        config([
            'services.evolution.fake' => false,
            'services.evolution.base_url' => 'http://evolution.test',
            'services.evolution.resolve_url' => null,
            'services.evolution.api_key' => 'test-key',
            'whatsapp.webhook_url' => 'https://prospect.test/webhooks/evolution',
            'whatsapp.webhook_token' => 'segredo',
        ]);

        Http::fake([
            'http://evolution.test/instance/create' => Http::response([
                'instance' => ['instanceName' => 'prospect-1-abc', 'status' => 'connecting'],
                'hash' => 'fake-hash',
            ], 200),
            '*' => Http::response(['message' => 'erro no webhook'], 500),
        ]);

        $user = User::factory()->create();

        $number = WhatsappNumberService::create($user, 'WhatsApp pessoal');

        $this->assertDatabaseHas('whatsapp_numbers', ['id' => $number->id]);
        $this->assertSame(WhatsappNumberStatus::Connecting, $number->status);
    }

    public function test_command_reconfigures_all_connected_numbers(): void
    {
        config([
            'whatsapp.webhook_url' => 'https://prospect.test/webhooks/evolution',
            'whatsapp.webhook_token' => 'segredo',
        ]);

        $user = User::factory()->create();
        $first = WhatsappNumber::factory()->connected()->forUser($user)->create();
        $second = WhatsappNumber::factory()->connected()->forUser($user)->create();
        $pending = WhatsappNumber::factory()->forUser($user)->create();

        $this->artisan('whatsapp:configure-webhook')
            ->expectsOutputToContain('Webhooks configurados: 2 sucesso(s), 0 falha(s).')
            ->assertSuccessful();

        foreach ([$first, $second] as $number) {
            $webhook = EvolutionClient::fakeWebhook($number->instance_name);

            $this->assertNotNull($webhook);
            $this->assertSame('https://prospect.test/webhooks/evolution', $webhook['webhook']['url']);
            $this->assertTrue($webhook['webhook']['enabled']);
            $this->assertSame(['messages.upsert'], $webhook['webhook']['events']);
            $this->assertSame(['X-Webhook-Token' => 'segredo'], $webhook['webhook']['headers']);
        }

        $this->assertNull(EvolutionClient::fakeWebhook($pending->instance_name));
    }

    public function test_command_reports_failures_and_keeps_going(): void
    {
        config([
            'services.evolution.fake' => false,
            'services.evolution.base_url' => 'http://evolution.test',
            'services.evolution.resolve_url' => null,
            'services.evolution.api_key' => 'test-key',
            'whatsapp.webhook_url' => 'https://prospect.test/webhooks/evolution',
            'whatsapp.webhook_token' => 'segredo',
        ]);

        $user = User::factory()->create();
        WhatsappNumber::factory()->connected()->forUser($user)->create(['instance_name' => 'good-instance']);
        WhatsappNumber::factory()->connected()->forUser($user)->create(['instance_name' => 'bad-instance']);

        Http::fake([
            'http://evolution.test/webhook/set/good-instance' => Http::response(['webhook' => []], 200),
            '*' => Http::response(['message' => 'erro'], 500),
        ]);

        $this->artisan('whatsapp:configure-webhook')
            ->expectsOutputToContain('Webhooks configurados: 1 sucesso(s), 1 falha(s).')
            ->expectsOutputToContain('Falha ao configurar o webhook do número')
            ->assertFailed();

        Http::assertSent(fn (ClientRequest $request): bool => str_contains($request->url(), '/webhook/set/bad-instance'));
    }

    public function test_command_fails_when_webhook_url_is_missing(): void
    {
        config(['whatsapp.webhook_url' => null]);

        $user = User::factory()->create();
        $number = WhatsappNumber::factory()->connected()->forUser($user)->create();

        $this->artisan('whatsapp:configure-webhook')
            ->expectsOutputToContain('WHATSAPP_WEBHOOK_URL não configurada.')
            ->assertFailed();

        $this->assertNull(EvolutionClient::fakeWebhook($number->instance_name));
    }
}
