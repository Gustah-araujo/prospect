<?php

declare(strict_types=1);

namespace Tests\Feature\Background;

use App\Ai\Agents\ProspectAgent;
use App\Enums\ProspectRunStatus;
use App\Models\ProspectRun;
use App\Models\User;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Events\ToolFailed;
use Laravel\Ai\Events\ToolInvoked;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class LogAiToolCallTest extends TestCase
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

    public function test_it_logs_a_successful_tool_call_without_its_arguments(): void
    {
        $run = $this->prospectRun();
        $agent = new ProspectAgent($run);

        Event::dispatch(new ToolInvoked(
            'inv-1',
            'tool-inv-1',
            $agent,
            Mockery::mock(Tool::class),
            ['email' => 'lead@example.com', 'phone' => '5511999998888'],
            'result',
            12.3,
        ));

        $event = $this->logged[0];

        $this->assertSame('ai.tool.called', $event->message);
        $this->assertSame('tool-inv-1', $event->context['tool_invocation_id']);
        $this->assertSame(12.3, $event->context['duration_ms']);
        $this->assertSame('success', $event->context['status']);
        $this->assertSame($run->id, $event->context['run_id']);

        $this->assertArrayNotHasKey('arguments', $event->context);
        $this->assertStringNotContainsString('lead@example.com', json_encode($event->context));
        $this->assertStringNotContainsString('5511999998888', json_encode($event->context));
    }

    public function test_it_logs_a_failed_tool_call_with_the_exception(): void
    {
        $run = $this->prospectRun();
        $agent = new ProspectAgent($run);

        Event::dispatch(new ToolFailed(
            'inv-1',
            'tool-inv-1',
            $agent,
            Mockery::mock(Tool::class),
            ['email' => 'lead@example.com'],
            new RuntimeException('tool boom'),
            5.0,
        ));

        $event = $this->logged[0];

        $this->assertSame('ai.tool.failed', $event->message);
        $this->assertSame('error', $event->level);
        $this->assertSame('tool boom', $event->context['error']['message']);
        $this->assertStringNotContainsString('lead@example.com', json_encode($event->context));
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
