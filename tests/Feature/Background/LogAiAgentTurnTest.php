<?php

declare(strict_types=1);

namespace Tests\Feature\Background;

use App\Ai\Agents\ProspectAgent;
use App\Enums\ProspectRunStatus;
use App\Models\ProspectRun;
use App\Models\User;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Collection as IlluminateCollection;
use Illuminate\Support\Facades\Event;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Providers\TextProvider;
use Laravel\Ai\Events\AgentFailed;
use Laravel\Ai\Events\AgentPrompted;
use Laravel\Ai\Prompts\AgentPrompt;
use Laravel\Ai\Responses\AgentResponse;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class LogAiAgentTurnTest extends TestCase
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

    public function test_it_logs_a_completed_turn_with_usage_cost_and_run_context(): void
    {
        $run = $this->prospectRun();
        $agent = new ProspectAgent($run);
        $response = new AgentResponse(
            'inv-1',
            'ok',
            new TextUsage(inputTokens: 1_000, outputTokens: 200, cacheReadInputTokens: 400, cacheWriteInputTokens: 100, reasoningTokens: 20),
            new Meta('opencode', 'claude-haiku-5-5'),
        );

        Event::dispatch(new AgentPrompted('inv-1', $this->prompt($agent), $response));

        $this->assertCount(1, $this->logged);
        $event = $this->logged[0];

        $this->assertSame('ai.turn.completed', $event->message);
        $this->assertSame('ProspectAgent', $event->context['agent']);
        $this->assertSame('opencode', $event->context['provider']);
        $this->assertSame('claude-haiku-5-5', $event->context['model']);
        $this->assertSame(1_000, $event->context['usage']['input_tokens']);
        $this->assertSame(200, $event->context['usage']['output_tokens']);
        $this->assertSame(400, $event->context['usage']['cache_read_input_tokens']);
        $this->assertSame(20, $event->context['usage']['reasoning_tokens']);
        $this->assertSame('prospect_run', $event->context['run_type']);
        $this->assertSame($run->id, $event->context['run_id']);
        $this->assertSame($run->user_id, $event->context['user_id']);
        $this->assertGreaterThan(0.0, $event->context['cost_usd']);

        $run->refresh();

        $this->assertSame(1_000, $run->tokens_in);
        $this->assertSame(200, $run->tokens_out);
        $this->assertSame(1, $run->turn_count);
    }

    public function test_it_logs_a_failed_turn_with_the_exception(): void
    {
        $run = $this->prospectRun();
        $agent = new ProspectAgent($run);

        Event::dispatch(new AgentFailed('inv-1', $this->prompt($agent), new RuntimeException('LLM indisponível')));

        $this->assertSame('ai.turn.failed', $this->logged[0]->message);
        $this->assertSame('error', $this->logged[0]->level);
        $this->assertSame('LLM indisponível', $this->logged[0]->context['error']['message']);
        $this->assertSame($run->id, $this->logged[0]->context['run_id']);
    }

    public function test_agents_without_a_usage_target_are_logged_without_a_run(): void
    {
        $agent = Mockery::mock(Agent::class);
        $response = new AgentResponse('inv-1', 'ok', new TextUsage(10, 5), new Meta('opencode', 'claude-haiku-5-5'));

        Event::dispatch(new AgentPrompted('inv-1', $this->prompt($agent), $response));

        $this->assertSame('ai.turn.completed', $this->logged[0]->message);
        $this->assertArrayNotHasKey('run_id', $this->logged[0]->context);
    }

    private function prompt(Agent $agent): AgentPrompt
    {
        return new AgentPrompt(
            $agent,
            'Inicie a prospecção.',
            new IlluminateCollection,
            Mockery::mock(TextProvider::class),
            'claude-haiku-5-5',
        );
    }

    private function prospectRun(): ProspectRun
    {
        return ProspectRun::query()->create([
            'user_id' => User::factory()->create()->id,
            'city' => 'Blumenau, SC',
            'keywords' => ['odontológicas'],
            'status' => ProspectRunStatus::Running,
        ]);
    }
}
