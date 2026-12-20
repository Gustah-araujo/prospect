<?php

declare(strict_types=1);

namespace Tests\Feature\Background;

use App\Services\WhatsappWebhookService;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class WebhookBackgroundLogTest extends TestCase
{
    /** @var list<MessageLogged> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->logged = [];

        Event::listen(MessageLogged::class, function (MessageLogged $event): void {
            $this->logged[] = $event;
        });
    }

    public function test_the_evolution_webhook_is_logged_without_the_payload_body(): void
    {
        config(['whatsapp.webhook_token' => 'testing-token']);

        $this->mock(WhatsappWebhookService::class)
            ->shouldReceive('handle')
            ->once();

        $response = $this->postJson('/webhooks/evolution', [
            'instance' => 'prospect-1',
            'event' => 'messages.upsert',
            'data' => [
                'key' => ['remoteJid' => '5511999998888', 'id' => 'MSG-1'],
                'message' => ['conversation' => 'olá, quero saber mais'],
            ],
        ], ['X-Webhook-Token' => 'testing-token']);

        $response->assertOk();

        $this->assertCount(1, $this->logged);
        $event = $this->logged[0];

        $this->assertSame('webhook.evolution.received', $event->message);
        $this->assertSame('messages.upsert', $event->context['event']);
        $this->assertSame('prospect-1', $event->context['instance']);
        $this->assertArrayHasKey('bytes', $event->context);

        $serialized = json_encode($event->context);
        $this->assertStringNotContainsString('5511999998888', (string) $serialized);
        $this->assertStringNotContainsString('olá, quero saber mais', (string) $serialized);
    }

    public function test_a_missing_or_wrong_token_is_not_logged(): void
    {
        config(['whatsapp.webhook_token' => 'testing-token']);

        $this->postJson('/webhooks/evolution', ['instance' => 'x'], ['X-Webhook-Token' => 'wrong'])
            ->assertUnauthorized();

        $this->assertCount(0, $this->logged);
    }
}
