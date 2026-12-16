<?php

declare(strict_types=1);

namespace Tests\Feature\Prospect;

use App\Ai\Agents\ProspectAgent;
use App\Enums\ProspectRunStatus;
use App\Jobs\RunProspectAgentTurn;
use App\Models\ProspectRun;
use App\Models\User;
use App\Services\ProspectRunService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class RunProspectAgentTurnJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_turn_prompts_the_agent_with_the_start_message_and_stores_the_conversation(): void
    {
        $run = $this->makeRun();
        ProspectAgent::fake(['Prospecção iniciada.']);

        (new RunProspectAgentTurn($run))->handle(app(ProspectRunService::class));

        ProspectAgent::assertPrompted(ProspectRunService::START_MESSAGE);

        $run->refresh();
        $this->assertNotNull($run->conversation_id);
        $this->assertDatabaseHas('agent_conversation_messages', [
            'conversation_id' => $run->conversation_id,
            'role' => 'user',
            'content' => ProspectRunService::START_MESSAGE,
        ]);
    }

    public function test_delayed_turn_resumes_the_same_conversation_with_the_resume_message(): void
    {
        $run = $this->makeRun([
            'conversation_id' => 'conv-existing',
            'scraper_job_id' => 'job-1',
            'status' => ProspectRunStatus::AwaitingScrape,
            'next_check_at' => now()->subMinute(),
        ]);
        ProspectAgent::fake(['Job ainda em andamento.']);

        (new RunProspectAgentTurn($run))->handle(app(ProspectRunService::class));

        ProspectAgent::assertPrompted(ProspectRunService::RESUME_MESSAGE);
    }

    public function test_terminal_runs_do_not_prompt_the_agent(): void
    {
        $run = $this->makeRun(['status' => ProspectRunStatus::Completed]);
        ProspectAgent::fake([]);

        (new RunProspectAgentTurn($run))->handle(app(ProspectRunService::class));

        ProspectAgent::assertPromptedTimes(0);
    }

    public function test_a_turn_that_cannot_start_a_scraper_job_marks_the_run_as_failed(): void
    {
        $run = $this->makeRun();
        ProspectAgent::fake(['Não foi possível conectar ao scraper.']);

        (new RunProspectAgentTurn($run))->handle(app(ProspectRunService::class));

        $run->refresh();
        $this->assertSame(ProspectRunStatus::Failed, $run->status);
        $this->assertSame('Não foi possível conectar ao scraper.', $run->error);
        $this->assertNull($run->next_check_at);
    }

    public function test_agent_failures_mark_the_run_as_failed(): void
    {
        $run = $this->makeRun();
        ProspectAgent::fake(fn (): string => throw new RuntimeException('LLM indisponível'));

        (new RunProspectAgentTurn($run))->handle(app(ProspectRunService::class));

        $run->refresh();
        $this->assertSame(ProspectRunStatus::Failed, $run->status);
        $this->assertSame('LLM indisponível', $run->error);
        $this->assertNull($run->next_check_at);
    }

    public function test_a_run_with_a_scraper_job_left_unscheduled_gets_a_fallback_delayed_check(): void
    {
        Queue::fake();
        $now = Carbon::parse('2026-12-14 10:00:00');
        $this->travelTo($now);

        $run = $this->makeRun([
            'conversation_id' => 'conv-existing',
            'scraper_job_id' => 'job-1',
            'status' => ProspectRunStatus::AwaitingScrape,
            'next_check_at' => null,
        ]);
        ProspectAgent::fake(['Vou aguardar.']);

        (new RunProspectAgentTurn($run))->handle(app(ProspectRunService::class));

        $run->refresh();
        $this->assertSame(ProspectRunStatus::AwaitingScrape, $run->status);
        $this->assertNotNull($run->next_check_at);
        $this->assertTrue(
            $run->next_check_at->equalTo(
                $now->copy()->addMinutes(ProspectRunService::CHECK_DELAY_MINUTES)
            )
        );

        Queue::assertPushed(RunProspectAgentTurn::class, fn (RunProspectAgentTurn $job): bool => $job->run->is($run)
            && $job->delay instanceof Carbon
            && $job->delay->equalTo(
                $now->copy()->addMinutes(ProspectRunService::CHECK_DELAY_MINUTES)
            ));
    }

    public function test_a_run_whose_stale_next_check_was_left_behind_gets_a_fallback_delayed_check(): void
    {
        Queue::fake();
        $now = Carbon::parse('2026-12-14 10:00:00');
        $this->travelTo($now);

        $run = $this->makeRun([
            'conversation_id' => 'conv-existing',
            'scraper_job_id' => 'job-1',
            'status' => ProspectRunStatus::AwaitingScrape,
            // A check that was already due and never rescheduled: the exact
            // state that used to leave a run awaiting the scraper forever.
            'next_check_at' => $now->copy()->subMinutes(5),
        ]);
        ProspectAgent::fake(['Vou aguardar.']);

        (new RunProspectAgentTurn($run))->handle(app(ProspectRunService::class));

        $run->refresh();
        $this->assertSame(ProspectRunStatus::AwaitingScrape, $run->status);
        $this->assertNotNull($run->next_check_at);
        $this->assertTrue($run->next_check_at->isFuture());
        $this->assertTrue(
            $run->next_check_at->equalTo(
                $now->copy()->addMinutes(ProspectRunService::CHECK_DELAY_MINUTES)
            )
        );

        Queue::assertPushed(RunProspectAgentTurn::class);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeRun(array $overrides = []): ProspectRun
    {
        $user = User::factory()->create();

        return ProspectRun::query()->create(array_merge([
            'user_id' => $user->id,
            'city' => 'Blumenau, SC',
            'keywords' => ['odontológicas'],
            'status' => ProspectRunStatus::Running,
        ], $overrides));
    }
}
