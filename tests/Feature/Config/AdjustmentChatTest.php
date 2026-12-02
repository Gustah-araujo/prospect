<?php

declare(strict_types=1);

namespace Tests\Feature\Config;

use App\Ai\Agents\AdjustmentAgent;
use App\Ai\Agents\ScriptedAdjustmentAgent;
use App\Models\AgentConfig;
use App\Models\User;
use App\Services\AgentConfigService;
use App\Services\ConfigAdjustmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

/**
 * CONF-04 (conversational adjustment): the adjustment chat page, guarded
 * to complete configs (pending users go back to the onboarding), with its
 * own persistent transcript and the shared `onboarding-chat` throttle
 * bucket.
 *
 * Every test that crosses a chat turn pins `ai.onboarding_fake`
 * explicitly: the `.env` local can have AI_ONBOARDING_FAKE=true, and the
 * test cannot depend on the environment it runs in.
 */
class AdjustmentChatTest extends TestCase
{
    use RefreshDatabase;

    private function completedUser(): User
    {
        $user = User::factory()->create();

        AgentConfig::factory()->completed()->forUser($user)->create();

        return $user;
    }

    public function test_adjust_page_renders_with_an_empty_transcript(): void
    {
        $user = $this->completedUser();

        $this->actingAs($user)
            ->get(route('config-adjust.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Config/Adjust')
                ->where('messages', [])
                ->where('adjustment_conversation_id', null));
    }

    public function test_adjust_page_redirects_pending_users_to_onboarding(): void
    {
        // No config row at all.
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('config-adjust.show'))
            ->assertRedirect(route('onboarding.show'));

        // An incomplete config row is still pending: adjusting what does
        // not exist makes no sense — the onboarding chat is the flow that
        // fills it.
        $incomplete = User::factory()->create();

        AgentConfig::factory()->forUser($incomplete)->create([
            'service_description' => 'Consultor financeiro.',
            'niches' => null,
            'tone_summary' => null,
        ]);

        $this->actingAs($incomplete)
            ->get(route('config-adjust.show'))
            ->assertRedirect(route('onboarding.show'));
    }

    public function test_adjust_mutation_endpoints_redirect_pending_users_to_onboarding(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('config-adjust.start'))
            ->assertRedirect(route('onboarding.show'));

        $this->actingAs($user)
            ->post(route('config-adjust.message'), ['message' => 'oi'])
            ->assertRedirect(route('onboarding.show'));

        // The guard fired before anything was persisted.
        $this->assertDatabaseCount('agent_conversation_messages', 0);
    }

    public function test_start_creates_the_conversation_and_replies_asking_what_to_adjust(): void
    {
        config(['ai.onboarding_fake' => true]);

        $user = $this->completedUser();

        $this->actingAs($user)
            ->post(route('config-adjust.start'))
            ->assertRedirect(route('config-adjust.show'));

        // The fixed start message opened the ADJUSTMENT conversation —
        // separate from the onboarding one: both sides of the turn are
        // stored and the config points at it.
        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertNotNull($config->adjustment_conversation_id);
        $this->assertNull($config->onboarding_conversation_id);
        $this->assertDatabaseHas('agent_conversation_messages', [
            'conversation_id' => $config->adjustment_conversation_id,
            'role' => 'user',
            'content' => ConfigAdjustmentService::START_MESSAGE,
        ]);

        // The scripted agent answers the start message with the
        // adjustment opener — the dialogue asks WHAT to change, it is
        // not an interview.
        $latestReply = DB::table('agent_conversation_messages')
            ->where('role', 'assistant')
            ->orderByDesc('id')
            ->value('content');

        $this->assertStringContainsStringIgnoringCase('o que você quer', (string) $latestReply);

        // The config identity was not touched by opening the chat.
        $this->assertTrue(AgentConfigService::isComplete($user));
    }

    public function test_double_start_adds_no_turn(): void
    {
        config(['ai.onboarding_fake' => true]);

        $user = $this->completedUser();

        $this->actingAs($user)
            ->post(route('config-adjust.start'))
            ->assertRedirect(route('config-adjust.show'));

        $conversationId = AgentConfig::query()->where('user_id', $user->id)->value('adjustment_conversation_id');

        // Double-start guard: a second click (or a stale tab posting
        // again) is a no-op — no new turn, no new conversation.
        $this->actingAs($user)
            ->post(route('config-adjust.start'))
            ->assertRedirect(route('config-adjust.show'));

        $this->assertDatabaseCount('agent_conversation_messages', 2);
        $this->assertSame(
            $conversationId,
            AgentConfig::query()->where('user_id', $user->id)->value('adjustment_conversation_id'),
        );
    }

    public function test_adjusting_the_tone_touches_only_the_tone(): void
    {
        config(['ai.onboarding_fake' => true]);

        $user = $this->completedUser();

        AgentConfigService::recordStyleExample($user, 'Cenário um.', 'Resposta um.');
        AgentConfigService::recordStyleExample($user, 'Cenário dois.', 'Resposta dois.');

        $this->actingAs($user)
            ->post(route('config-adjust.message'), ['message' => 'Quero um tom mais formal e objetivo'])
            ->assertRedirect(route('config-adjust.show'));

        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        // The tone changed (the scripted fake quotes the request)...
        $this->assertStringContainsStringIgnoringCase('formal', (string) $config->tone_summary);

        // ...and NOTHING else did: description, niches and the recorded
        // examples are exactly as they were.
        $this->assertSame('Criação de sites institucionais para pequenos negócios.', $config->service_description);
        $this->assertSame('Clínicas, restaurantes e escritórios de advocacia.', $config->niches);
        $this->assertCount(2, $config->style_examples);
        $this->assertSame('Cenário um.', $config->style_examples[0]['scenario']);
        $this->assertSame('Cenário dois.', $config->style_examples[1]['scenario']);

        // The reply confirms the change and offers to keep adjusting.
        $latestReply = DB::table('agent_conversation_messages')
            ->where('role', 'assistant')
            ->orderByDesc('id')
            ->value('content');

        $this->assertStringContainsStringIgnoringCase('tom de conversa', (string) $latestReply);
    }

    public function test_removing_an_example_deletes_only_that_one(): void
    {
        config(['ai.onboarding_fake' => true]);

        $user = $this->completedUser();

        AgentConfigService::recordStyleExample($user, 'Cenário um.', 'Resposta um.');
        AgentConfigService::recordStyleExample($user, 'Cenário dois.', 'Resposta dois.');
        AgentConfigService::recordStyleExample($user, 'Cenário três.', 'Resposta três.');

        $this->actingAs($user)
            ->post(route('config-adjust.message'), ['message' => 'Quero remover um exemplo de estilo'])
            ->assertRedirect(route('config-adjust.show'));

        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();
        $examples = $config->style_examples;

        // The scripted fake deletes deterministically: the FIRST
        // recorded example goes, the other two stay exactly as they were.
        $this->assertCount(2, $examples);
        $this->assertSame('Cenário dois.', $examples[0]['scenario']);
        $this->assertSame('Cenário três.', $examples[1]['scenario']);

        // The identity fields were not touched by the removal.
        $this->assertSame('Criação de sites institucionais para pequenos negócios.', $config->service_description);
        $this->assertSame('Clínicas, restaurantes e escritórios de advocacia.', $config->niches);
        $this->assertSame('Consultivo, direto e sem jargão técnico.', $config->tone_summary);
    }

    public function test_the_config_stays_complete_across_scripted_adjustments(): void
    {
        config(['ai.onboarding_fake' => true]);

        $user = $this->completedUser();

        AgentConfigService::recordStyleExample($user, 'Cenário um.', 'Resposta um.');

        $completedAt = $user->agentConfig()->firstOrFail()->config_completed_at;

        // A tone change...
        $this->actingAs($user)
            ->post(route('config-adjust.message'), ['message' => 'Quero um tom mais descontraído'])
            ->assertRedirect(route('config-adjust.show'));

        // ...and an example removal, in the same conversation.
        $this->actingAs($user)
            ->post(route('config-adjust.message'), ['message' => 'Quero remover um exemplo de estilo'])
            ->assertRedirect(route('config-adjust.show'));

        // Neither adjustment re-locked the app: the CONF-03 gate only
        // opens, no adjustment closes it again — and the timestamp was
        // not re-stamped either.
        $config = AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        $this->assertTrue(AgentConfigService::isComplete($user));
        $this->assertTrue($completedAt->equalTo($config->config_completed_at));
        $this->assertSame([], $config->style_examples);
    }

    /**
     * The scripted state machine walked directly — deterministic, no
     * HTTP, no queue. Covers the two dialogue paths the HTTP walk
     * tests never drive: the nothing-removable refusal (the config's
     * only example is a legacy row without an id) and the generic
     * fallback for a message that matches no keyword.
     */
    public function test_scripted_agent_walks_the_full_state_table(): void
    {
        $agent = new ScriptedAdjustmentAgent;

        $user = User::factory()->create();

        // A completed config whose single style example predates the
        // per-example id: nothing in it is removable by id.
        AgentConfig::factory()->completed()->forUser($user)->create([
            'style_examples' => [
                ['scenario' => 'Legado sem id.', 'response' => 'Resposta legado.'],
            ],
        ]);

        $config = fn (): AgentConfig => AgentConfig::query()->where('user_id', $user->id)->firstOrFail();

        // State 1 — the fixed start CTA is a turn-opener, never read as
        // data: the machine answers with the adjustment question.
        $opener = $agent->reply($user, ConfigAdjustmentService::START_MESSAGE);

        $this->assertStringContainsStringIgnoringCase('o que você quer', $opener);

        // State 2 (nothing removable) — the legacy example carries no
        // id, so the removal is refused in pt-BR and the row is left
        // exactly as it was (the write-side normalization only runs on
        // an actual write).
        $refusal = $agent->reply($user, 'Quero remover um exemplo de estilo');

        $this->assertStringContainsStringIgnoringCase('não encontrei', $refusal);
        $this->assertCount(1, $config()->style_examples);
        $this->assertArrayNotHasKey('id', $config()->style_examples[0]);

        // State 3 — the tone request IS the tone: quoted verbatim into
        // the canned summary, and nothing else moves.
        $tone = $agent->reply($user, 'Quero um tom mais formal e objetivo');

        $this->assertStringContainsStringIgnoringCase('tom de conversa', $tone);
        $this->assertSame(
            'Tom ajustado na conversa: Quero um tom mais formal e objetivo',
            $config()->tone_summary,
        );

        // State 4 — anything else: the generic adjustment question,
        // with no write.
        $generic = $agent->reply($user, 'oi');

        $this->assertStringContainsStringIgnoringCase('Claro!', $generic);

        $after = $config();

        $this->assertSame('Criação de sites institucionais para pequenos negócios.', $after->service_description);
        $this->assertSame('Clínicas, restaurantes e escritórios de advocacia.', $after->niches);
        $this->assertCount(1, $after->style_examples);
    }

    public function test_adjust_endpoints_share_the_rate_limit_bucket_with_onboarding(): void
    {
        config(['ai.onboarding_fake' => true]);

        $user = $this->completedUser();

        // 19 onboarding turns + 1 adjust start = the 20 turns/minute of
        // the shared `onboarding-chat` bucket — the next turn of ANY
        // chat endpoint 429s.
        for ($i = 0; $i < 19; $i++) {
            $this->actingAs($user)
                ->post(route('onboarding.message'), ['message' => "mensagem {$i}"])
                ->assertRedirect(route('onboarding.show'));
        }

        $this->actingAs($user)
            ->post(route('config-adjust.start'))
            ->assertRedirect(route('config-adjust.show'));

        $this->actingAs($user)
            ->post(route('config-adjust.message'), ['message' => 'uma a mais'])
            ->assertTooManyRequests();
    }

    /**
     * The provider failure now lives in the JOB: reported first (never
     * silent), window closed, nothing persisted — the request
     * redirects clean with no flash; the user-facing failure arrives
     * through the polling.
     */
    public function test_provider_failure_is_reported_closes_the_window_and_touches_nothing(): void
    {
        config(['ai.onboarding_fake' => false]);

        $user = $this->completedUser();

        AdjustmentAgent::fake(fn (): string => throw new RuntimeException('LLM indisponível'));

        Log::shouldReceive('error')
            ->once()
            ->withArgs(fn (string $message): bool => $message === 'LLM indisponível');

        $this->actingAs($user)
            ->post(route('config-adjust.message'), ['message' => 'oi'])
            ->assertRedirect(route('config-adjust.show'))
            ->assertSessionMissing('error');

        // Nothing was persisted: no adjustment conversation was opened,
        // and the window closed in the job's `finally`.
        $this->assertDatabaseHas('agent_configs', [
            'user_id' => $user->id,
            'adjustment_conversation_id' => null,
        ]);
        $this->assertDatabaseCount('agent_conversations', 0);
        $this->assertDatabaseCount('agent_conversation_messages', 0);
        $this->assertNull(AgentConfig::query()->where('user_id', $user->id)->value('chat_pending_since'));
    }

    public function test_message_requires_a_non_empty_max_2000_string(): void
    {
        $user = $this->completedUser();

        $this->actingAs($user)
            ->post(route('config-adjust.message'), ['message' => ''])
            ->assertInvalid(['message' => 'Escreva uma mensagem para o assistente.']);

        $this->actingAs($user)
            ->post(route('config-adjust.message'), ['message' => str_repeat('a', 2001)])
            ->assertInvalid(['message' => 'A mensagem não pode ter mais de 2000 caracteres.']);

        // Validation happens before the service: nothing was persisted.
        $this->assertDatabaseCount('agent_conversation_messages', 0);
    }
}
