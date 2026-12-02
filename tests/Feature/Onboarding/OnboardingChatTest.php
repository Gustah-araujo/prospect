<?php

declare(strict_types=1);

namespace Tests\Feature\Onboarding;

use App\Ai\Agents\OnboardingAgent;
use App\Ai\Agents\ScriptedOnboardingAgent;
use App\Models\AgentConfig;
use App\Models\User;
use App\Services\AgentConfigService;
use App\Services\OnboardingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

/**
 * ONB-01 (pulável + conversa persistida + retomada) e ONB-02 (fluxo de
 * simulação via agente roteirizado): a página de chat de onboarding, o
 * endpoint de mensagem com throttle e o agente determinístico que
 * substitui o LLM quando `AI_ONBOARDING_FAKE` está ligado — zero
 * chamadas reais de API.
 *
 * Todo teste que atravessa o turno de chat prende `ai.onboarding_fake`
 * explicitamente: o `.env` local pode ter `AI_ONBOARDING_FAKE=true`, e o
 * teste não pode depender do ambiente em que roda.
 */
class OnboardingChatTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Sete turnos do roteiro: saudação, serviço, nichos e as quatro
     * respostas de arquétipo — o caminho mínimo que completa a config
     * no modo roteirizado (a simulação caminha os quatro arquétipos
     * pós-template: curioso, com dúvidas, sem interesse e interessado
     * — a resposta de escalação ao humano).
     *
     * @return list<array{0: string, 1: string}>
     */
    private function scriptedTurns(): array
    {
        return [
            ['oi', 'profissão'],
            ['Sou consultor financeiro para autônomos', 'nichos'],
            ['Atendo MEIs e autônomos; não atendo empresas de grande porte', 'Bruno'],
            ['Oi Bruno! Te explico rapidamente: eu monto o financeiro do seu negócio — quer que eu te conte como funciona?', 'Marina'],
            ['Oi Marina! O valor depende do escopo — se fizer sentido, o dono detalha com você', 'Rafael'],
            ['Entendo, Rafael! Te mostro os resultados no primeiro mês e você decide', 'Camila'],
            ['Camila, que ótimo! Vou pedir ao dono para te chamar no WhatsApp', 'concluído'],
        ];
    }

    public function test_onboarding_page_renders_with_an_empty_transcript(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('onboarding.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Onboarding/Index')
                ->where('messages', [])
                ->where('onboarding_conversation_id', null));
    }

    public function test_chat_turn_persists_both_messages_and_saves_the_conversation_id(): void
    {
        config(['ai.onboarding_fake' => false]);

        $user = User::factory()->create();

        OnboardingAgent::fake(['Olá! Vamos configurar o seu assistente.']);

        $this->actingAs($user)
            ->post(route('onboarding.message'), ['message' => 'oi'])
            ->assertRedirect(route('onboarding.show'));

        // RemembersConversations stored both sides of the turn and the
        // service pointed the config at the conversation (retomada).
        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertNotNull($config->onboarding_conversation_id);
        $this->assertDatabaseHas('agent_conversation_messages', [
            'conversation_id' => $config->onboarding_conversation_id,
            'role' => 'user',
            'content' => 'oi',
        ]);
        $this->assertDatabaseHas('agent_conversation_messages', [
            'conversation_id' => $config->onboarding_conversation_id,
            'role' => 'assistant',
            'content' => 'Olá! Vamos configurar o seu assistente.',
        ]);
    }

    public function test_the_next_turn_continues_the_same_conversation(): void
    {
        config(['ai.onboarding_fake' => false]);

        $user = User::factory()->create();

        OnboardingAgent::fake([
            'Primeira resposta do assistente.',
            'Segunda resposta do assistente.',
        ]);

        $this->actingAs($user)
            ->post(route('onboarding.message'), ['message' => 'oi'])
            ->assertRedirect(route('onboarding.show'));

        $firstConversationId = AgentConfig::query()->where('user_id', $user->id)->value('onboarding_conversation_id');

        $this->actingAs($user)
            ->post(route('onboarding.message'), ['message' => 'sou designer'])
            ->assertRedirect(route('onboarding.show'));

        // The second turn continues the stored conversation — the id is
        // stable and the transcript accumulates both turns.
        $secondConversationId = AgentConfig::query()->where('user_id', $user->id)->value('onboarding_conversation_id');

        $this->assertSame($firstConversationId, $secondConversationId);

        $this->actingAs($user)
            ->get(route('onboarding.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('messages', 4));
    }

    public function test_scripted_flow_completes_the_config_over_http_turns(): void
    {
        config(['ai.onboarding_fake' => true]);

        $user = User::factory()->create();

        foreach ($this->scriptedTurns() as [$message, $expectedInReply]) {
            $this->actingAs($user)
                ->post(route('onboarding.message'), ['message' => $message])
                ->assertRedirect(route('onboarding.show'));

            // The scripted reply for each state is canned pt-BR: the
            // newest assistant row answered what the turn asked for.
            $latestReply = DB::table('agent_conversation_messages')
                ->where('role', 'assistant')
                ->orderByDesc('id')
                ->value('content');

            $this->assertStringContainsStringIgnoringCase($expectedInReply, (string) $latestReply);
        }

        // Seven turns completed the identity: service, niches, four style
        // examples (one per simulated archetype) and the tone summary
        // (ONB-02 via the scripted flow).
        $this->assertTrue(AgentConfigService::isComplete($user));

        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertNotNull($config->config_completed_at);
        $this->assertCount(4, $config->style_examples);
        $this->assertSame('Cordial, direto e sem jargões técnicos.', $config->tone_summary);

        // The transcript is visible on GET: 14 stored messages (7 turns × 2).
        $this->actingAs($user)
            ->get(route('onboarding.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('messages', 14));
    }

    public function test_scripted_agent_walks_the_state_table(): void
    {
        $agent = new ScriptedOnboardingAgent;
        $user = User::factory()->create();

        // State 1 — greeting: acknowledges and asks the profession,
        // saving nothing yet (the config row does not even exist).
        $greeting = $agent->reply($user, 'oi');

        $this->assertStringContainsStringIgnoringCase('profissão', $greeting);
        $this->assertDatabaseCount('agent_configs', 0);

        // State 2 — the substantive message is read literally as the
        // service answer: canned summary quoting the user + asks niches.
        $service = $agent->reply($user, 'Sou consultor financeiro para autônomos.');

        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertStringContainsStringIgnoringCase('consultor financeiro', (string) $config->service_description);
        $this->assertNull($config->niches);
        $this->assertStringContainsStringIgnoringCase('nichos', $service);

        // State 3 — the niches answer is saved and the first lead
        // archetype is presented (ONB-02): Bruno, curious, framed as
        // having already answered the initial template message.
        $niches = $agent->reply($user, 'Atendo MEIs e autônomos.');

        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertStringContainsStringIgnoringCase('MEIs', (string) $config->niches);
        $this->assertStringContainsStringIgnoringCase('Bruno', $niches);
        $this->assertNull($config->style_examples);

        // State 4 (cycle 1 of 4) — the Bruno reply records style
        // example #1 and the doubting persona (with the price
        // question) follows; nothing is complete yet.
        $second = $agent->reply($user, 'Oi Bruno! Te explico rapidamente como funciona.');

        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertCount(1, $config->style_examples);
        $this->assertStringContainsStringIgnoringCase('Bruno', $config->style_examples[0]['scenario']);
        $this->assertSame('Oi Bruno! Te explico rapidamente como funciona.', $config->style_examples[0]['response']);
        $this->assertStringContainsStringIgnoringCase('Marina', $second);
        $this->assertNull($config->tone_summary);
        $this->assertNull($config->config_completed_at);

        // State 5 (cycle 2 of 4) — example #2 is recorded (the price
        // doubt, answered without negotiating — the details go to the
        // human) and the skeptical persona follows.
        $third = $agent->reply($user, 'Oi Marina! O valor depende do escopo — se fazer sentido, o dono detalha com você.');

        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertCount(2, $config->style_examples);
        $this->assertStringContainsStringIgnoringCase('Marina', $config->style_examples[1]['scenario']);
        $this->assertStringContainsStringIgnoringCase('Rafael', $third);
        $this->assertNull($config->tone_summary);

        // State 6 (cycle 3 of 4) — example #3 is recorded (the
        // skeptic, handled without pressure) and the interested lead
        // closes the rehearsal. Three examples already meet the
        // CompleteOnboarding floor — but the scripted walk only
        // completes after the fourth archetype, the escalation.
        $fourth = $agent->reply($user, 'Entendo, Rafael! Te mostro os resultados no primeiro mês.');

        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertCount(3, $config->style_examples);
        $this->assertStringContainsStringIgnoringCase('Rafael', $config->style_examples[2]['scenario']);
        $this->assertStringContainsStringIgnoringCase('Camila', $fourth);
        $this->assertNull($config->tone_summary);
        $this->assertNull($config->config_completed_at);

        // State 7 (cycle 4 of 4) — example #4 records (the escalation
        // reply to the interested lead, the message that hands the
        // conversation to the human), the canned tone summary is
        // saved, the config completes and the agent says goodbye.
        $farewell = $agent->reply($user, 'Camila, que ótimo! Vou pedir ao dono para te chamar no WhatsApp.');

        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertSame('Cordial, direto e sem jargões técnicos.', $config->tone_summary);
        $this->assertCount(4, $config->style_examples);
        $this->assertStringContainsStringIgnoringCase('Camila', $config->style_examples[3]['scenario']);
        $this->assertNotNull($config->config_completed_at);
        $this->assertStringContainsStringIgnoringCase('concluído', $farewell);

        // Already complete: farewell again, without any new write.
        $again = $agent->reply($user, 'obrigado');

        $this->assertStringContainsStringIgnoringCase('concluído', $again);
        $this->assertCount(4, $config->refresh()->style_examples);
    }

    /**
     * The fixed start CTA message must NOT be read as the service
     * answer (state 5): the machine answers it with the opening
     * question and writes nothing — otherwise the CTA would corrupt
     * the service_description with "Vamos começar o onboarding".
     */
    public function test_scripted_agent_treats_the_start_message_as_an_opener(): void
    {
        $agent = new ScriptedOnboardingAgent;
        $user = User::factory()->create();

        $reply = $agent->reply($user, OnboardingService::START_MESSAGE);

        $this->assertStringContainsStringIgnoringCase('profissão', $reply);
        $this->assertDatabaseCount('agent_configs', 0);
    }

    public function test_start_creates_the_conversation_and_replies_with_the_opening_question(): void
    {
        config(['ai.onboarding_fake' => true]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('onboarding.start'))
            ->assertRedirect(route('onboarding.show'));

        // The fixed start message opened the conversation: both sides
        // of the turn are stored and the config points at it.
        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertNotNull($config->onboarding_conversation_id);
        $this->assertDatabaseHas('agent_conversation_messages', [
            'conversation_id' => $config->onboarding_conversation_id,
            'role' => 'user',
            'content' => OnboardingService::START_MESSAGE,
        ]);

        // The scripted agent answers the start message with the
        // opening question — reading it as data would corrupt the
        // service answer.
        $latestReply = DB::table('agent_conversation_messages')
            ->where('role', 'assistant')
            ->orderByDesc('id')
            ->value('content');

        $this->assertStringContainsStringIgnoringCase('profissão', (string) $latestReply);
        $this->assertNull($config->service_description);

        // The transcript shows on GET: the start message + the reply.
        $this->actingAs($user)
            ->get(route('onboarding.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('messages', 2));
    }

    public function test_start_with_an_existing_conversation_adds_no_turn(): void
    {
        config(['ai.onboarding_fake' => true]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('onboarding.start'))
            ->assertRedirect(route('onboarding.show'));

        $conversationId = AgentConfig::query()->where('user_id', $user->id)->value('onboarding_conversation_id');

        // Double-start guard: a second click (or a stale tab posting
        // again) is a no-op — no new turn, no new conversation.
        $this->actingAs($user)
            ->post(route('onboarding.start'))
            ->assertRedirect(route('onboarding.show'));

        $this->assertDatabaseCount('agent_conversation_messages', 2);
        $this->assertSame(
            $conversationId,
            AgentConfig::query()->where('user_id', $user->id)->value('onboarding_conversation_id'),
        );
    }

    public function test_message_endpoint_is_rate_limited(): void
    {
        config(['ai.onboarding_fake' => true]);

        $user = User::factory()->create();

        // throttle:20,1 — the first twenty turns go through.
        for ($i = 0; $i < 20; $i++) {
            $this->actingAs($user)
                ->post(route('onboarding.message'), ['message' => "mensagem {$i}"])
                ->assertRedirect(route('onboarding.show'));
        }

        $this->actingAs($user)
            ->post(route('onboarding.message'), ['message' => 'vigésima primeira'])
            ->assertTooManyRequests();
    }

    /**
     * The start CTA and the message composer draw from ONE bucket
     * (named limiter `onboarding-chat`): the fixed start message
     * cannot be used to double the turn budget.
     */
    public function test_start_and_message_share_the_rate_limit_bucket(): void
    {
        config(['ai.onboarding_fake' => true]);

        $user = User::factory()->create();

        // 19 message turns + 1 start = the 20 turns/minute of the
        // shared bucket — the 21st turn of ANY chat endpoint 429s.
        for ($i = 0; $i < 19; $i++) {
            $this->actingAs($user)
                ->post(route('onboarding.message'), ['message' => "mensagem {$i}"])
                ->assertRedirect(route('onboarding.show'));
        }

        $this->actingAs($user)
            ->post(route('onboarding.start'))
            ->assertRedirect(route('onboarding.show'));

        $this->actingAs($user)
            ->post(route('onboarding.message'), ['message' => 'uma a mais'])
            ->assertTooManyRequests();
    }

    /**
     * The provider failure now lives in the JOB: the failure is
     * reported first (never silent) and the user-facing side surfaces
     * through the page polling — the request itself redirects clean,
     * with no flash, and nothing is persisted.
     */
    public function test_provider_failure_touches_nothing_and_leaves_no_flash(): void
    {
        config(['ai.onboarding_fake' => false]);

        $user = User::factory()->create();

        OnboardingAgent::fake(fn (): string => throw new RuntimeException('LLM indisponível'));

        $this->actingAs($user)
            ->post(route('onboarding.message'), ['message' => 'oi'])
            ->assertRedirect(route('onboarding.show'))
            ->assertSessionMissing('error');

        // The config row exists (created by the pending window) but
        // nothing was recorded: no conversation, no messages, no
        // identity data — and the window closed in the job's `finally`.
        $this->assertDatabaseHas('agent_configs', [
            'user_id' => $user->id,
            'onboarding_conversation_id' => null,
            'service_description' => null,
        ]);
        $this->assertDatabaseCount('agent_conversations', 0);
        $this->assertDatabaseCount('agent_conversation_messages', 0);
        $this->assertNull(AgentConfig::query()->where('user_id', $user->id)->value('chat_pending_since'));
    }

    /**
     * The catch in the job must stay user-friendly on the surface but
     * never SILENT: the provider failure itself — a 402 from the
     * provider, an LLM timeout — has to reach the log.
     */
    public function test_provider_failure_is_reported_to_the_log(): void
    {
        config(['ai.onboarding_fake' => false]);

        $user = User::factory()->create();

        OnboardingAgent::fake(fn (): string => throw new RuntimeException('LLM indisponível'));

        // report() routes the exception to the handler, which logs it
        // at the ERROR level with the exception message — from inside
        // the queued job now.
        Log::shouldReceive('error')
            ->once()
            ->withArgs(fn (string $message): bool => $message === 'LLM indisponível');

        $this->actingAs($user)
            ->post(route('onboarding.message'), ['message' => 'oi'])
            ->assertRedirect(route('onboarding.show'))
            ->assertSessionMissing('error');

        $this->assertNull(AgentConfig::query()->where('user_id', $user->id)->value('chat_pending_since'));
    }

    /**
     * The start CTA failure path mirrors the message one: reported
     * from the job, window closed, nothing persisted — the user-facing
     * failure arrives through the polling.
     */
    public function test_start_provider_failure_is_reported_and_touches_nothing(): void
    {
        config(['ai.onboarding_fake' => false]);

        $user = User::factory()->create();

        OnboardingAgent::fake(fn (): string => throw new RuntimeException('LLM indisponível'));

        Log::shouldReceive('error')
            ->once()
            ->withArgs(fn (string $message): bool => $message === 'LLM indisponível');

        $this->actingAs($user)
            ->post(route('onboarding.start'))
            ->assertRedirect(route('onboarding.show'))
            ->assertSessionMissing('error');

        // Nothing was persisted: no conversation, no messages.
        $this->assertDatabaseHas('agent_configs', [
            'user_id' => $user->id,
            'onboarding_conversation_id' => null,
            'service_description' => null,
        ]);
        $this->assertDatabaseCount('agent_conversations', 0);
        $this->assertDatabaseCount('agent_conversation_messages', 0);
        $this->assertNull(AgentConfig::query()->where('user_id', $user->id)->value('chat_pending_since'));
    }

    public function test_message_requires_a_non_empty_max_2000_string(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('onboarding.message'), ['message' => ''])
            ->assertInvalid(['message' => 'Escreva uma mensagem para o assistente.']);

        $this->actingAs($user)
            ->post(route('onboarding.message'), ['message' => str_repeat('a', 2001)])
            ->assertInvalid(['message' => 'A mensagem não pode ter mais de 2000 caracteres.']);

        // Validation happens before the service: nothing was persisted.
        $this->assertDatabaseCount('agent_configs', 0);
        $this->assertDatabaseCount('agent_conversation_messages', 0);
    }
}
