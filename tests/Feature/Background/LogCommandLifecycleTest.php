<?php

declare(strict_types=1);

namespace Tests\Feature\Background;

use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event as ScheduleEvent;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Mockery;
use RuntimeException;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Tests\TestCase;

class LogCommandLifecycleTest extends TestCase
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

    public function test_a_successful_command_is_logged_from_start_to_finish(): void
    {
        $input = new ArrayInput([]);
        $output = new NullOutput;

        Event::dispatch(new CommandStarting('lead-enrichment:schedule', $input, $output));
        Event::dispatch(new CommandFinished('lead-enrichment:schedule', $input, $output, 0));

        $started = $this->logged[0] ?? null;
        $finished = $this->logged[1] ?? null;

        $this->assertNotNull($started);
        $this->assertNotNull($finished);
        $this->assertSame('command.started', $started->message);
        $this->assertSame('lead-enrichment:schedule', $started->context['command']);
        $this->assertSame('command.finished', $finished->message);
        $this->assertSame(0, $finished->context['exit_code']);
        $this->assertSame('success', $finished->context['status']);
    }

    public function test_a_command_that_exits_non_zero_is_logged_as_an_error(): void
    {
        Event::dispatch(new CommandStarting('failing:command', new ArrayInput([]), new NullOutput));
        Event::dispatch(new CommandFinished('failing:command', new ArrayInput([]), new NullOutput, 1));

        $this->assertSame('command.finished', $this->logged[1]->message);
        $this->assertSame('error', $this->logged[1]->level);
        $this->assertSame(1, $this->logged[1]->context['exit_code']);
        $this->assertSame('failed', $this->logged[1]->context['status']);
    }

    public function test_a_scheduled_task_is_logged_with_its_runtime(): void
    {
        $task = $this->scheduleEvent('lead-enrichment:schedule');

        Event::dispatch(new ScheduledTaskStarting($task));
        Event::dispatch(new ScheduledTaskFinished($task, 1.5));

        $this->assertSame('schedule.started', $this->logged[0]->message);
        $this->assertSame('lead-enrichment:schedule', $this->logged[0]->context['command']);
        $this->assertSame('schedule.finished', $this->logged[1]->message);
        $this->assertSame(1500.0, $this->logged[1]->context['runtime_ms']);
        $this->assertSame('success', $this->logged[1]->context['status']);
    }

    public function test_a_failed_scheduled_task_logs_the_exception(): void
    {
        $task = $this->scheduleEvent('lead-enrichment:schedule');

        Event::dispatch(new ScheduledTaskFailed($task, new RuntimeException('scheduler boom'), 2.0));

        $this->assertSame('schedule.failed', $this->logged[0]->message);
        $this->assertSame('error', $this->logged[0]->level);
        $this->assertSame('scheduler boom', $this->logged[0]->context['error']['message']);
        $this->assertSame(2000.0, $this->logged[0]->context['runtime_ms']);
    }

    public function test_a_skipped_scheduled_task_is_logged(): void
    {
        $task = $this->scheduleEvent('lead-enrichment:schedule');

        Event::dispatch(new ScheduledTaskSkipped($task));

        $this->assertSame('schedule.skipped', $this->logged[0]->message);
        $this->assertSame('skipped', $this->logged[0]->context['status']);
    }

    private function scheduleEvent(string $command): ScheduleEvent
    {
        $task = Mockery::mock(ScheduleEvent::class);
        $task->command = $command;

        return $task;
    }
}
