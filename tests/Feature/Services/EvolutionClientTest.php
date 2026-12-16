<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Services\EvolutionClient;
use App\Services\EvolutionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EvolutionClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.evolution.base_url' => 'http://evolution.test',
            'services.evolution.resolve_url' => null,
            'services.evolution.api_key' => 'test-key',
            'services.evolution.timeout' => 5,
            'services.evolution.fake' => false,
        ]);

        EvolutionClient::fakeReset();
    }

    public function test_create_instance_posts_with_api_key_and_integration(): void
    {
        Http::fake([
            'http://evolution.test/instance/create' => Http::response([
                'instance' => ['instanceName' => 'prospect-1-abc', 'status' => 'connecting'],
                'hash' => 'hash-1',
            ], 200),
        ]);

        $result = app(EvolutionClient::class)->createInstance('prospect-1-abc', 'WHATSAPP-BAILEYS');

        $this->assertSame('prospect-1-abc', $result['instance']['instanceName']);

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://evolution.test/instance/create'
            && $request->method() === 'POST'
            && $request->header('apikey') === ['test-key']
            && $request['instanceName'] === 'prospect-1-abc'
            && $request['integration'] === 'WHATSAPP-BAILEYS'
            && $request['qrcode'] === true);
    }

    public function test_requests_use_resolve_url_and_keep_public_host(): void
    {
        config(['services.evolution.resolve_url' => 'http://evolution-api:8080']);

        Http::fake([
            'http://evolution-api:8080/instance/create' => Http::response(['ok' => true], 200),
        ]);

        app(EvolutionClient::class)->createInstance('prospect-1-abc');

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://evolution-api:8080/instance/create'
            && $request->header('Host') === ['evolution.test']);
    }

    public function test_connection_state_is_normalized(): void
    {
        Http::fake([
            'http://evolution.test/instance/connectionState/prospect-1-abc' => Http::response([
                'instance' => ['instanceName' => 'prospect-1-abc', 'state' => 'open'],
            ], 200),
        ]);

        $this->assertSame('open', app(EvolutionClient::class)->connectionState('prospect-1-abc'));
    }

    public function test_qr_code_returns_base64(): void
    {
        // O endpoint `connect` devolve o QR na raiz da resposta.
        Http::fake([
            'http://evolution.test/instance/connect/prospect-1-abc' => Http::response([
                'base64' => 'data:image/png;base64,AAA',
                'count' => 1,
            ], 200),
        ]);

        $this->assertSame('data:image/png;base64,AAA', app(EvolutionClient::class)->qrCode('prospect-1-abc'));
    }

    public function test_qr_code_accepts_the_nested_shape_from_create(): void
    {
        Http::fake([
            'http://evolution.test/instance/connect/prospect-1-abc' => Http::response([
                'qrcode' => ['base64' => 'data:image/png;base64,BBB'],
            ], 200),
        ]);

        $this->assertSame('data:image/png;base64,BBB', app(EvolutionClient::class)->qrCode('prospect-1-abc'));
    }

    public function test_fetch_instance_finds_by_name(): void
    {
        Http::fake([
            'http://evolution.test/instance/fetchInstances' => Http::response([
                ['name' => 'other', 'number' => '5599999999999'],
                ['name' => 'prospect-1-abc', 'number' => '5547992071071', 'connectionStatus' => 'open'],
            ], 200),
        ]);

        $instance = app(EvolutionClient::class)->fetchInstance('prospect-1-abc');

        $this->assertNotNull($instance);
        $this->assertSame('5547992071071', $instance['number']);
    }

    public function test_unsuccessful_response_raises_evolution_exception(): void
    {
        Http::fake([
            'http://evolution.test/instance/create' => Http::response(['message' => 'erro'], 500),
        ]);

        $this->expectException(EvolutionException::class);

        app(EvolutionClient::class)->createInstance('prospect-1-abc');
    }

    public function test_connection_failure_raises_evolution_exception(): void
    {
        Http::fake([
            'http://evolution.test/instance/create' => Http::response([], 500),
        ]);

        $this->expectException(EvolutionException::class);

        app(EvolutionClient::class)->createInstance('prospect-1-abc');
    }

    public function test_fake_mode_never_calls_http(): void
    {
        config(['services.evolution.fake' => true]);

        Http::fake();

        $client = app(EvolutionClient::class);
        $client->createInstance('prospect-1-abc');

        $this->assertSame('connecting', $client->connectionState('prospect-1-abc'));
        $this->assertNotNull($client->qrCode('prospect-1-abc'));

        Http::assertNothingSent();
    }

    public function test_send_text_posts_number_and_text_to_the_instance(): void
    {
        Http::fake([
            'http://evolution.test/message/sendText/prospect-1-abc' => Http::response([
                'key' => ['id' => '3EB0C1B0A1B2C3D4E5F6A7B8'],
                'status' => 'sent',
            ], 200),
        ]);

        $result = app(EvolutionClient::class)->sendText('prospect-1-abc', '5547999999999', 'Olá, tudo bem?');

        $this->assertSame('3EB0C1B0A1B2C3D4E5F6A7B8', $result['key']['id']);
        $this->assertSame('sent', $result['status']);

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://evolution.test/message/sendText/prospect-1-abc'
            && $request->method() === 'POST'
            && $request->header('apikey') === ['test-key']
            && $request->data() === ['number' => '5547999999999', 'text' => 'Olá, tudo bem?']);
    }

    public function test_set_webhook_posts_the_webhook_payload_to_the_instance(): void
    {
        $webhook = [
            'url' => 'https://prospect.test/webhooks/evolution',
            'enabled' => true,
            'events' => ['messages.upsert'],
            'headers' => ['X-Webhook-Token' => 'segredo'],
        ];

        Http::fake([
            'http://evolution.test/webhook/set/prospect-1-abc' => Http::response([
                'instanceName' => 'prospect-1-abc',
                'webhook' => $webhook,
            ], 200),
        ]);

        $result = app(EvolutionClient::class)
            ->setWebhook('prospect-1-abc', $webhook['url'], ['messages.upsert'], true, ['X-Webhook-Token' => 'segredo']);

        $this->assertSame('prospect-1-abc', $result['instanceName']);
        $this->assertSame($webhook, $result['webhook']);

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://evolution.test/webhook/set/prospect-1-abc'
            && $request->method() === 'POST'
            && $request->header('apikey') === ['test-key']
            && $request->data() === ['webhook' => $webhook]);
    }

    public function test_set_webhook_can_be_disabled_without_headers(): void
    {
        Http::fake([
            'http://evolution.test/webhook/set/prospect-1-abc' => Http::response(['webhook' => []], 200),
        ]);

        app(EvolutionClient::class)->setWebhook('prospect-1-abc', 'https://prospect.test/hook', ['messages.upsert'], false);

        Http::assertSent(fn (ClientRequest $request): bool => $request['webhook'] === [
            'url' => 'https://prospect.test/hook',
            'enabled' => false,
            'events' => ['messages.upsert'],
            'headers' => [],
        ]);
    }

    public function test_get_webhook_returns_the_configured_webhook(): void
    {
        $webhook = [
            'enabled' => true,
            'url' => 'https://prospect.test/webhooks/evolution',
            'events' => ['messages.upsert'],
            'headers' => ['X-Webhook-Token' => 'segredo'],
        ];

        Http::fake([
            'http://evolution.test/webhook/find/prospect-1-abc' => Http::response([
                'instanceName' => 'prospect-1-abc',
                'webhook' => $webhook,
            ], 200),
        ]);

        $result = app(EvolutionClient::class)->getWebhook('prospect-1-abc');

        $this->assertSame($webhook, $result['webhook']);

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://evolution.test/webhook/find/prospect-1-abc'
            && $request->method() === 'GET'
            && $request->header('apikey') === ['test-key']);
    }

    public function test_get_webhook_returns_null_when_the_api_returns_null(): void
    {
        Http::fake([
            'http://evolution.test/webhook/find/prospect-1-abc' => Http::response(null, 200),
        ]);

        $this->assertNull(app(EvolutionClient::class)->getWebhook('prospect-1-abc'));
    }

    public function test_get_webhook_returns_null_for_an_empty_body_or_object(): void
    {
        Http::fake([
            'http://evolution.test/webhook/find/empty-body' => Http::response('', 200),
            'http://evolution.test/webhook/find/empty-object' => Http::response('{}', 200),
        ]);

        $client = app(EvolutionClient::class);

        $this->assertNull($client->getWebhook('empty-body'));
        $this->assertNull($client->getWebhook('empty-object'));
    }

    public function test_get_webhook_failure_raises_evolution_exception(): void
    {
        Http::fake([
            'http://evolution.test/webhook/find/prospect-1-abc' => Http::response(['message' => 'instance not found'], 404),
        ]);

        $this->expectException(EvolutionException::class);
        $this->expectExceptionMessage('instance not found');

        app(EvolutionClient::class)->getWebhook('prospect-1-abc');
    }

    public function test_fake_send_text_records_the_message_and_returns_a_deterministic_key(): void
    {
        config(['services.evolution.fake' => true]);
        Http::fake();

        $client = app(EvolutionClient::class);

        $first = $client->sendText('prospect-1-abc', '5547999999999', 'Olá!');
        $second = $client->sendText('prospect-1-abc', '5547999999999', 'Tudo bem?');

        $this->assertSame('sent', $first['status']);
        $this->assertSame('sent', $second['status']);
        $this->assertStringStartsWith('fake-', $first['key']['id']);
        $this->assertStringStartsWith('fake-', $second['key']['id']);
        $this->assertNotSame($first['key']['id'], $second['key']['id']);
        $this->assertSame([
            ['instance' => 'prospect-1-abc', 'number' => '5547999999999', 'text' => 'Olá!'],
            ['instance' => 'prospect-1-abc', 'number' => '5547999999999', 'text' => 'Tudo bem?'],
        ], EvolutionClient::fakeSentMessages());

        Http::assertNothingSent();
    }

    public function test_fake_webhooks_are_stored_per_instance_until_reset(): void
    {
        config(['services.evolution.fake' => true]);
        Http::fake();

        $client = app(EvolutionClient::class);
        $webhook = [
            'url' => 'https://prospect.test/webhooks/evolution',
            'enabled' => true,
            'events' => ['messages.upsert'],
            'headers' => ['X-Webhook-Token' => 'segredo'],
        ];

        $this->assertNull($client->getWebhook('prospect-1-abc'));

        $result = $client->setWebhook('prospect-1-abc', $webhook['url'], ['messages.upsert'], true, ['X-Webhook-Token' => 'segredo']);

        $this->assertSame(['webhook' => $webhook], $result);
        $this->assertSame(['webhook' => $webhook], $client->getWebhook('prospect-1-abc'));
        $this->assertSame(['webhook' => $webhook], EvolutionClient::fakeWebhook('prospect-1-abc'));
        $this->assertNull(EvolutionClient::fakeWebhook('other-instance'));

        Http::assertNothingSent();

        EvolutionClient::fakeReset();

        $this->assertNull(EvolutionClient::fakeWebhook('prospect-1-abc'));
        $this->assertSame([], EvolutionClient::fakeSentMessages());
    }
}
