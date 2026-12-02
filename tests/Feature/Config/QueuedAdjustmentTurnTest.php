<?php

declare(strict_types=1);

namespace Tests\Feature\Config;

use App\Ai\Agents\AdjustmentAgent;
use App\Jobs\ProcessAgentChatTurn;
use App\Models\AgentConfig;
use App\Models\User;
use App\Services\ChatPendingService;
use App\Services\ConfigAdjustmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\TestCase;

/**
 * Queued chat turns (rework), adjustment side: the CONF-04 endpoints
 * dispatch ProcessAgentChatTurn with the adjustment mode and share
 * the pending window with the onboarding chat — one turn per user,
 * however they talk to the assistant.
 *
 * The phpunit suite runs QUEUE_CONNECTION=sync, so the job executes
 * inline inside the request; these tests pin the async contract
 * itself (dispatch + window, the cross-chat guard, the failure path
 * and the render-side self-heal).
 */
class QueuedAdjustmentTurnTest extends TestCase
{
    use RefreshDatabase;

    private function completedUser(): User
    {
        $user = User::factory()->create();

        AgentConfig::factory()->completed()->forUser($user)->create();

        return $user;
    }

    public function test_message_dispatches_the_turn_job_with_the_adjustment_mode(): void
    {
        Queue::fake();

        $user = $this->completedUser();

        $this->actingAs($user)
            ->post(route('config-adjust.message'), ['message' => 'Quero um tom mais formal'])
            ->assertRedirect(route('config-adjust.show'));

        Queue::assertPushed(ProcessAgentChatTurn::class, fn (ProcessAgentChatTurn $job): bool => $job->user->is($user)
            && $job->message === 'Quero um tom mais formal'
            && $job->mode === 'adjustment');

        $this->assertNotNull(AgentConfig::query()->where('user_id', $user->id)->value('chat_pending_since'));
        $this->assertDatabaseCount('agent_conversation_messages', 0);
    }

    public function test_start_dispatches_the_turn_job_with_the_fixed_start_message(): void
    {
        Queue::fake();

        $user = $this->completedUser();

        $this->actingAs($user)
            ->post(route('config-adjust.start'))
            ->assertRedirect(route('config-adjust.show'));

        Queue::assertPushed(ProcessAgentChatTurn::class, fn (ProcessAgentChatTurn $job): bool => $job->user->is($user)
            && $job->message === ConfigAdjustmentService::START_MESSAGE
            && $job->mode === 'adjustment');

        $this->assertNotNull(AgentConfig::query()->where('user_id', $user->id)->value('chat_pending_since'));
    }

    public function test_the_sync_queue_runs_the_turn_inline_and_closes_the_window(): void
    {
        config(['ai.onboarding_fake' => true]);

        $user = $this->completedUser();

        $this->actingAs($user)
            ->post(route('config-adjust.message'), ['message' => 'Quero um tom mais formal'])
            ->assertRedirect(route('config-adjust.show'));

        $this->assertNull(AgentConfig::query()->where('user_id', $user->id)->value('chat_pending_since'));

        $this->actingAs($user)
            ->get(route('config-adjust.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('chat_pending', false)
                ->has('messages', 2));
    }

    public function test_a_turn_in_flight_refuses_the_onboarding_chat_too(): void
    {
        Queue::fake();

        $user = $this->completedUser();

        $this->actingAs($user)
            ->post(route('config-adjust.message'), ['message' => 'Quero um tom mais formal'])
            ->assertRedirect(route('config-adjust.show'));

        // ONE window per user, however they talk to the assistant:
        // the onboarding composer waits while the adjustment turn runs.
        $this->actingAs($user)
            ->post(route('onboarding.message'), ['message' => 'oi'])
            ->assertInvalid(['message' => 'Aguarde o agente responder.']);

        Queue::assertPushed(ProcessAgentChatTurn::class, 1);
    }

    public function test_a_failing_turn_is_reported_and_still_closes_the_window(): void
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

        $this->assertNull(AgentConfig::query()->where('user_id', $user->id)->value('chat_pending_since'));
        $this->assertDatabaseCount('agent_conversation_messages', 0);
    }

    public function test_a_stale_pending_window_self_heals_on_render(): void
    {
        $user = $this->completedUser();

        AgentConfig::query()->where('user_id', $user->id)->update([
            'chat_pending_since' => now()->subMinutes(ChatPendingService::STALE_AFTER_MINUTES + 1),
        ]);

        $this->actingAs($user)
            ->get(route('config-adjust.show'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('chat_pending', false));

        $this->assertNull(AgentConfig::query()->where('user_id', $user->id)->value('chat_pending_since'));
    }
}
