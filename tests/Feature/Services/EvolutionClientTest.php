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
}
