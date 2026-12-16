<?php

declare(strict_types=1);

namespace Tests\Feature\Whatsapp;

use App\Jobs\ProcessWhatsappTurnJob;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappMessage;
use App\Models\WhatsappNumber;
use App\Services\EvolutionClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * WA-03: the public Evolution webhook authenticates with the X-Webhook-Token
 * header (fail-closed), resolves the instance/number and the active
 * conversation by normalized target JID, dedups by message key, persists the
 * inbound body (text or media marker) and dispatches the queued turn — all
 * without touching the request cycle with an LLM/HTTP call.
 */
class WhatsappWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const INSTANCE = 'prospect-webhook-test';

    private const TOKEN = 'segredo-do-webhook';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.evolution.fake' => true,
            'whatsapp.webhook_token' => self::TOKEN,
        ]);

        EvolutionClient::fakeReset();
    }

    /**
     * A connected number with a fixed instance name and an active conversation
     * whose target JID is the lead's phone in plain digits.
     *
     * @return array{0: WhatsappNumber, 1: WhatsappConversation}
     */
    private function conversation(): array
    {
        $user = User::factory()->create();
        $number = WhatsappNumber::factory()->forUser($user)->connected()->create([
            'instance_name' => self::INSTANCE,
        ]);
        $lead = Opportunity::factory()
            ->forContact(Contact::factory()->for($user)->create(['phone' => '5511988887777']))
            ->create();

        $conversation = WhatsappConversation::factory()->forOpportunity($lead)->create([
            'whatsapp_number_id' => $number->id,
            'target_jid' => '5511988887777',
        ]);

        return [$number, $conversation];
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>
     */
    private function payload(
        string $remoteJid,
        string $id,
        array $message,
        bool $fromMe = false,
        string $instance = self::INSTANCE,
        string $event = 'messages.upsert',
    ): array {
        return [
            'event' => $event,
            'instance' => $instance,
            'data' => [
                'key' => [
                    'remoteJid' => $remoteJid,
                    'fromMe' => $fromMe,
                    'id' => $id,
                ],
                'messageTimestamp' => 1700000000,
                'message' => $message,
            ],
        ];
    }

    public function test_valid_inbound_message_is_stored_and_dispatches_the_turn_job(): void
    {
        Queue::fake();

        [, $conversation] = $this->conversation();

        $response = $this->post(route('webhooks.evolution'), $this->payload(
            '5511988887777@s.whatsapp.net',
            '3EB0WEBHOOK1',
            ['conversation' => 'Olá, tenho interesse'],
        ), ['X-Webhook-Token' => self::TOKEN]);

        $response->assertOk()->assertJson(['status' => 'ok']);

        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_conversation_id' => $conversation->id,
            'message_key' => '3EB0WEBHOOK1',
            'from_me' => 0,
            'body' => 'Olá, tenho interesse',
            'media_type' => null,
        ]);

        Queue::assertPushed(
            ProcessWhatsappTurnJob::class,
            fn (ProcessWhatsappTurnJob $job): bool => $job->conversation->is($conversation),
        );
    }

    public function test_extended_text_message_is_stored(): void
    {
        Queue::fake();

        [, $conversation] = $this->conversation();

        $this->post(route('webhooks.evolution'), $this->payload(
            '5511988887777@s.whatsapp.net',
            '3EB0EXTENDED',
            ['extendedTextMessage' => ['text' => 'Mensagem estendida']],
        ), ['X-Webhook-Token' => self::TOKEN])->assertOk();

        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_conversation_id' => $conversation->id,
            'message_key' => '3EB0EXTENDED',
            'body' => 'Mensagem estendida',
        ]);
    }

    public function test_media_message_is_stored_with_a_marker(): void
    {
        Queue::fake();

        [, $conversation] = $this->conversation();

        $this->post(route('webhooks.evolution'), $this->payload(
            '5511988887777@s.whatsapp.net',
            '3EB0MEDIA',
            ['imageMessage' => ['url' => 'https://example.com/image.jpg']],
        ), ['X-Webhook-Token' => self::TOKEN])->assertOk();

        $this->assertDatabaseHas('whatsapp_messages', [
            'whatsapp_conversation_id' => $conversation->id,
            'message_key' => '3EB0MEDIA',
            'body' => '<imagem>',
            'media_type' => 'image',
        ]);
    }

    public function test_duplicate_message_key_does_not_dispatch_a_second_turn(): void
    {
        Queue::fake();

        [, $conversation] = $this->conversation();
        $payload = $this->payload(
            '5511988887777@s.whatsapp.net',
            '3EB0DUPLICATE',
            ['conversation' => 'Olá'],
        );

        $this->post(route('webhooks.evolution'), $payload, ['X-Webhook-Token' => self::TOKEN])->assertOk();
        $this->post(route('webhooks.evolution'), $payload, ['X-Webhook-Token' => self::TOKEN])->assertOk();

        $this->assertSame(1, WhatsappMessage::query()->where('message_key', '3EB0DUPLICATE')->count());
        Queue::assertPushedTimes(ProcessWhatsappTurnJob::class, 1);
    }

    public function test_from_me_messages_are_ignored(): void
    {
        Queue::fake();

        [, $conversation] = $this->conversation();

        $this->post(route('webhooks.evolution'), $this->payload(
            '5511988887777@s.whatsapp.net',
            '3EB0FROMME',
            ['conversation' => 'Mensagem minha'],
            true,
        ), ['X-Webhook-Token' => self::TOKEN])->assertOk();

        $this->assertSame(0, $conversation->messages()->count());
        Queue::assertNotPushed(ProcessWhatsappTurnJob::class);
    }

    public function test_group_messages_are_ignored(): void
    {
        Queue::fake();

        [, $conversation] = $this->conversation();

        $this->post(route('webhooks.evolution'), $this->payload(
            '120363025986283456@g.us',
            '3EB0GROUP',
            ['conversation' => 'Mensagem de grupo'],
        ), ['X-Webhook-Token' => self::TOKEN])->assertOk();

        $this->assertSame(0, $conversation->messages()->count());
        Queue::assertNotPushed(ProcessWhatsappTurnJob::class);
    }

    public function test_status_broadcast_messages_are_ignored(): void
    {
        Queue::fake();

        [, $conversation] = $this->conversation();

        $this->post(route('webhooks.evolution'), $this->payload(
            'status@broadcast',
            '3EB0STATUS',
            ['conversation' => 'Status'],
        ), ['X-Webhook-Token' => self::TOKEN])->assertOk();

        $this->assertSame(0, $conversation->messages()->count());
        Queue::assertNotPushed(ProcessWhatsappTurnJob::class);
    }

    public function test_unknown_instance_is_ignored_with_no_effect(): void
    {
        Queue::fake();

        [, $conversation] = $this->conversation();

        $this->post(route('webhooks.evolution'), $this->payload(
            '5511988887777@s.whatsapp.net',
            '3EB0UNKNOWN',
            ['conversation' => 'Olá'],
            false,
            'instancia-desconhecida',
        ), ['X-Webhook-Token' => self::TOKEN])->assertOk();

        $this->assertSame(0, $conversation->messages()->count());
        Queue::assertNotPushed(ProcessWhatsappTurnJob::class);
    }

    public function test_other_events_are_ignored(): void
    {
        Queue::fake();

        [, $conversation] = $this->conversation();

        $this->post(route('webhooks.evolution'), $this->payload(
            '5511988887777@s.whatsapp.net',
            '3EB0EVENT',
            ['conversation' => 'Olá'],
            false,
            self::INSTANCE,
            'connection.update',
        ), ['X-Webhook-Token' => self::TOKEN])->assertOk();

        $this->assertSame(0, $conversation->messages()->count());
        Queue::assertNotPushed(ProcessWhatsappTurnJob::class);
    }

    public function test_missing_token_is_unauthorized(): void
    {
        [, $conversation] = $this->conversation();

        $this->post(route('webhooks.evolution'), $this->payload(
            '5511988887777@s.whatsapp.net',
            '3EB0NOTOKEN',
            ['conversation' => 'Olá'],
        ))->assertUnauthorized();

        $this->assertSame(0, $conversation->messages()->count());
    }

    public function test_wrong_token_is_unauthorized(): void
    {
        [, $conversation] = $this->conversation();

        $this->post(route('webhooks.evolution'), $this->payload(
            '5511988887777@s.whatsapp.net',
            '3EB0WRONGTOKEN',
            ['conversation' => 'Olá'],
        ), ['X-Webhook-Token' => 'token-errado'])->assertUnauthorized();

        $this->assertSame(0, $conversation->messages()->count());
    }

    public function test_unconfigured_token_is_not_found(): void
    {
        config(['whatsapp.webhook_token' => null]);

        [, $conversation] = $this->conversation();

        $this->post(route('webhooks.evolution'), $this->payload(
            '5511988887777@s.whatsapp.net',
            '3EB0NOTCONFIGURED',
            ['conversation' => 'Olá'],
        ), ['X-Webhook-Token' => 'qualquer-coisa'])->assertNotFound();

        $this->assertSame(0, $conversation->messages()->count());
    }
}
