<?php

declare(strict_types=1);

namespace Tests\Feature\Background;

use App\Jobs\EnrichLeadJob;
use App\Models\LeadEnrichmentRun;
use App\Support\BackgroundLogger;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobTimedOut;
use Illuminate\Support\Facades\Event;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class LogJobLifecycleTest extends TestCase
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

    public function test_it_logs_the_start_and_the_successful_finish_of_a_job(): void
    {
        $job = $this->job();

        Event::dispatch(new JobProcessing('database', $job));
        Event::dispatch(new JobProcessed('database', $job, 12.5));

        $this->assertCount(2, $this->logged);
        $this->assertSame('job.started', $this->logged[0]->message);
        $this->assertSame(EnrichLeadJob::class, $this->logged[0]->context['job']);
        $this->assertSame('job-1', $this->logged[0]->context['job_id']);
        $this->assertSame('default', $this->logged[0]->context['queue']);
        $this->assertSame('lead_enrichment_run', $this->logged[0]->context['run_type']);
        $this->assertSame('run-1', $this->logged[0]->context['run_id']);
        $this->assertSame('started', $this->logged[0]->context['status']);

        $this->assertSame('job.finished', $this->logged[1]->message);
        $this->assertSame(12.5, $this->logged[1]->context['duration_ms']);
        $this->assertSame('success', $this->logged[1]->context['status']);

        // The shared context must not leak into the next job on the worker.
        $this->assertSame([], BackgroundLogger::sharedContext());
    }

    public function test_it_logs_a_failed_job_with_the_exception(): void
    {
        $job = $this->job();

        Event::dispatch(new JobProcessing('database', $job));
        Event::dispatch(new JobFailed('database', $job, new RuntimeException('boom')));

        $failed = $this->logged[1];

        $this->assertSame('job.failed', $failed->message);
        $this->assertSame('error', $failed->level);
        $this->assertSame(RuntimeException::class, $failed->context['error']['class']);
        $this->assertSame('boom', $failed->context['error']['message']);
        $this->assertSame('run-1', $failed->context['run_id']);
        $this->assertSame([], BackgroundLogger::sharedContext());
    }

    public function test_it_logs_a_timed_out_job(): void
    {
        $job = $this->job();

        Event::dispatch(new JobTimedOut('database', $job, 300));

        $this->assertSame('job.timed_out', $this->logged[0]->message);
        $this->assertSame('error', $this->logged[0]->level);
        $this->assertSame(300, $this->logged[0]->context['timeout']);
        $this->assertSame([], BackgroundLogger::sharedContext());
    }

    private function job(): Job
    {
        $job = Mockery::mock(Job::class);
        $job->shouldReceive('getRawBody')->andReturn(json_encode([
            'displayName' => EnrichLeadJob::class,
            'data' => [
                ['displayName' => EnrichLeadJob::class, 'uuid' => 'job-uuid'],
                ['displayName' => LeadEnrichmentRun::class, 'uuid' => 'run-1'],
            ],
        ]));
        $job->shouldReceive('getJobId')->andReturn('job-1');
        $job->shouldReceive('getQueue')->andReturn('default');
        $job->shouldReceive('resolveName')->andReturn(EnrichLeadJob::class);
        $job->shouldReceive('attempts')->andReturn(1);
        $job->shouldReceive('payload')->andReturn([]);

        return $job;
    }
}
