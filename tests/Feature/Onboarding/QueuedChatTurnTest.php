<?php

declare(strict_types=1);

namespace Tests\Feature\Onboarding;

use App\Ai\Agents\OnboardingAgent;
use App\Jobs\ProcessAgentChatTurn;
use App\Models\AgentConfig;
use App\Models\User;
use App\Services\ChatPendingService;
use App\Services\OnboardingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

/**
 * Queued chat turns (rework), onboarding side: the POST endpoints are
 * now thin — open the pending window, dispatch ProcessAgentChatTurn,
 * redirect back fast — and the model call runs in the job.
 *
 * The phpunit suite runs QUEUE_CONNECTION=sync, so the job executes
 * inline inside the request: the flows that need the answer keep
 * seeing it immediately. These tests pin the async contract itself —
 * dispatch + window, the in-flight guard, the failure path and the
 * render-side self-heal.
 */
class QueuedChatTurnTest extends TestCase
{
    use RefreshDatabase;

    public function test_message_dispatches_the_turn_job_and_opens_the_pending_window(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('onboarding.message'), ['message' => 'oi'])
            ->assertRedirect(route('onboarding.show'));

        Queue::assertPushed(ProcessAgentChatTurn::class, fn (ProcessAgentChatTurn $job): bool => $job->user->is($user)
            && $job->message === 'oi'
            && $job->mode === 'onboarding');

        // The window is open and NOTHING ran in the request: the reply
        // arrives later, through the job.
        $this->assertNotNull(AgentConfig::query()->where('user_id', $user->id)->value('chat_pending_since'));
        $this->assertDatabaseCount('agent_conversation_messages', 0);

        // The render derives the polling state from the open window.
        $this->actingAs($user)
            ->get(route('onboarding.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('chat_pending', true)
                ->where('messages', []));
    }

    public function test_start_dispatches_the_turn_job_with_the_fixed_start_message(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('onboarding.start'))
            ->assertRedirect(route('onboarding.show'));

        Queue::assertPushed(ProcessAgentChatTurn::class, fn (ProcessAgentChatTurn $job): bool => $job->user->is($user)
            && $job->message === OnboardingService::START_MESSAGE
            && $job->mode === 'onboarding');

        $this->assertNotNull(AgentConfig::query()->where('user_id', $user->id)->value('chat_pending_since'));
    }

    public function test_start_with_an_existing_conversation_adds_no_window_and_no_turn(): void
    {
        config(['ai.onboarding_fake' => true]);

        $user = User::factory()->create();

        // Sync queue: the first start runs its turn inline and the
        // conversation exists when the (faked) second start lands.
        $this->actingAs($user)
            ->post(route('onboarding.start'))
            ->assertRedirect(route('onboarding.show'));

        Queue::fake();

        $this->actingAs($user)
            ->post(route('onboarding.start'))
            ->assertRedirect(route('onboarding.show'));

        // Async double-start guard (mirror of the service's): a stale
        // CTA click is a plain no-op — no second job, no window.
        Queue::assertNotPushed(ProcessAgentChatTurn::class);
        $this->assertDatabaseCount('agent_conversation_messages', 2);
        $this->assertNull(AgentConfig::query()->where('user_id', $user->id)->value('chat_pending_since'));
    }

    public function test_a_turn_in_flight_refuses_a_second_message(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('onboarding.message'), ['message' => 'oi'])
            ->assertRedirect(route('onboarding.show'));

        // While the turn is in flight the composer must wait: the
        // guard answers 422 and nothing new is dispatched.
        $this->actingAs($user)
            ->post(route('onboarding.message'), ['message' => 'outra'])
            ->assertInvalid(['message' => 'Aguarde o agente responder.']);

        // The start CTA draws from the same window: one turn per user.
        $this->actingAs($user)
            ->post(route('onboarding.start'))
            ->assertInvalid(['message' => 'Aguarde o agente responder.']);

        Queue::assertPushed(ProcessAgentChatTurn::class, 1);
    }

    public function test_the_sync_queue_runs_the_turn_inline_and_closes_the_window(): void
    {
        config(['ai.onboarding_fake' => true]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('onboarding.message'), ['message' => 'oi'])
            ->assertRedirect(route('onboarding.show'));

        // QUEUE_CONNECTION=sync: the job ran inside the request — the
        // window closed and the reply is already persisted.
        $this->assertNull(AgentConfig::query()->where('user_id', $user->id)->value('chat_pending_since'));

        $this->actingAs($user)
            ->get(route('onboarding.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('chat_pending', false)
                ->has('messages', 2));
    }

    public function test_a_failing_turn_is_reported_and_still_closes_the_window(): void
    {
        config(['ai.onboarding_fake' => false]);

        $user = User::factory()->create();

        OnboardingAgent::fake(fn (): string => throw new RuntimeException('LLM indisponível'));

        // The failure is reported first — never silent (the 402
        // lesson) — and the user-facing side lives in the polling: no
        // flash, the request redirects clean.
        Log::shouldReceive('error')
            ->once()
            ->withArgs(fn (string $message): bool => $message === 'LLM indisponível');

        $this->actingAs($user)
            ->post(route('onboarding.message'), ['message' => 'oi'])
            ->assertRedirect(route('onboarding.show'))
            ->assertSessionMissing('error');

        $this->assertNull(AgentConfig::query()->where('user_id', $user->id)->value('chat_pending_since'));
        $this->assertDatabaseCount('agent_conversation_messages', 0);
    }

    public function test_a_stale_pending_window_self_heals_on_render(): void
    {
        $user = User::factory()->create();

        // A window older than the stale limit belongs to a worker
        // that died mid-turn: the render clears it and treats the
        // chat as idle, so a lost worker never locks the user out.
        AgentConfig::query()->updateOrCreate(
            ['user_id' => $user->id],
            ['chat_pending_since' => now()->subMinutes(ChatPendingService::STALE_AFTER_MINUTES + 1)],
        );

        $this->actingAs($user)
            ->get(route('onboarding.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('chat_pending', false));

        $this->assertNull(AgentConfig::query()->where('user_id', $user->id)->value('chat_pending_since'));
    }
}
