<?php

declare(strict_types=1);

namespace Tests\Feature\Background;

use App\Support\BackgroundLogger;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

class BackgroundLoggerTest extends TestCase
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

    public function test_it_logs_an_event_on_the_background_channel_with_context(): void
    {
        BackgroundLogger::event('job.started', ['job' => 'EnrichLeadJob', 'run_id' => 'run-1']);

        $this->assertCount(1, $this->logged);
        $this->assertSame('job.started', $this->logged[0]->message);
        $this->assertSame('info', $this->logged[0]->level);
        $this->assertSame('EnrichLeadJob', $this->logged[0]->context['job']);
        $this->assertSame('run-1', $this->logged[0]->context['run_id']);
    }

    public function test_failure_logs_the_exception_class_and_message(): void
    {
        BackgroundLogger::failure('job.failed', new RuntimeException('boom'), ['run_id' => 'run-1']);

        $this->assertCount(1, $this->logged);
        $this->assertSame('job.failed', $this->logged[0]->message);
        $this->assertSame('error', $this->logged[0]->level);
        $this->assertSame('run-1', $this->logged[0]->context['run_id']);
        $this->assertSame(RuntimeException::class, $this->logged[0]->context['error']['class']);
        $this->assertSame('boom', $this->logged[0]->context['error']['message']);
    }

    public function test_it_redacts_sensitive_keys_recursively(): void
    {
        BackgroundLogger::event('ai.tool.called', [
            'tool' => 'FindContactInfo',
            'arguments' => [
                'email' => 'lead@example.com',
                'phone' => '5511999998888',
                'query' => 'nome do lead',
            ],
        ]);

        $arguments = $this->logged[0]->context['arguments'];

        $this->assertSame('[redacted]', $arguments['email']);
        $this->assertSame('[redacted]', $arguments['phone']);
        $this->assertSame('nome do lead', $arguments['query']);
    }

    public function test_shared_context_is_flushed(): void
    {
        BackgroundLogger::shareContext(['job_id' => 'job-1', 'run_id' => 'run-1']);

        $this->assertSame(['job_id' => 'job-1', 'run_id' => 'run-1'], BackgroundLogger::sharedContext());

        BackgroundLogger::flushContext();

        $this->assertSame([], BackgroundLogger::sharedContext());
    }
}
