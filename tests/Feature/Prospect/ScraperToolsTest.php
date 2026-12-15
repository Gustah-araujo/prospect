<?php

declare(strict_types=1);

namespace Tests\Feature\Prospect;

use App\Ai\Tools\CheckScraperJob;
use App\Ai\Tools\ScheduleScraperCheck;
use App\Ai\Tools\StartScraperJob;
use App\Enums\ProspectRunStatus;
use App\Jobs\RunProspectAgentTurn;
use App\Models\ProspectRun;
use App\Models\User;
use App\Services\ProspectRunService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Tools\Request;
use Tests\TestCase;

class ScraperToolsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.scraper.base_url' => 'http://scraper.test/']);
    }

    public function test_start_scraper_job_posts_the_expected_payload_and_saves_the_job_id(): void
    {
        $run = $this->makeRun(['depth' => 3, 'email' => false, 'fast_mode' => true, 'max_time' => 900, 'lang' => 'pt']);

        Http::fake([
            'http://scraper.test/api/v1/jobs' => Http::response(['id' => 'job-1'], 201),
        ]);

        $tool = new StartScraperJob($run);
        $result = $tool->handle(new Request([
            'keywords' => ['odontológicas', 'clínicas em Blumenau, SC'],
            'lat' => '-26.9195567',
            'lon' => '-49.0658025',
        ]));

        $this->assertStringContainsString('job-1', (string) $result);
        $this->assertSame('job-1', $run->refresh()->scraper_job_id);

        Http::assertSent(function (ClientRequest $request): bool {
            return $request->url() === 'http://scraper.test/api/v1/jobs'
                && $request['name'] === 'prospect:'.$this->runId
                && $request['keywords'] === ['odontológicas em Blumenau, SC', 'clínicas em Blumenau, SC']
                && $request['lat'] === '-26.9195567'
                && $request['lon'] === '-49.0658025'
                && $request['depth'] === 3
                && $request['email'] === false
                && $request['fast_mode'] === true
                && $request['extra_reviews'] === false
                && $request['max_time'] === 900
                && $request['lang'] === 'pt';
        });
    }

    public function test_start_scraper_job_refuses_to_start_a_second_job_for_the_same_run(): void
    {
        $run = $this->makeRun();
        $run->forceFill(['scraper_job_id' => 'job-existing'])->save();

        Http::fake();

        $this->expectException(ValidationException::class);

        try {
            (new StartScraperJob($run))->handle(new Request([
                'keywords' => ['odontológicas'],
                'lat' => '-26.9195567',
                'lon' => '-49.0658025',
            ]));
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_start_scraper_job_reports_scraper_errors(): void
    {
        $run = $this->makeRun();

        Http::fake([
            'http://scraper.test/api/v1/jobs' => Http::response(['message' => 'missing max time'], 422),
        ]);

        $this->expectException(ValidationException::class);

        (new StartScraperJob($run))->handle(new Request([
            'keywords' => ['odontológicas'],
            'lat' => '-26.9195567',
            'lon' => '-49.0658025',
        ]));
    }

    public function test_check_scraper_job_maps_working_and_ok_statuses(): void
    {
        $run = $this->makeRun();
        $run->forceFill(['scraper_job_id' => 'job-1'])->save();

        Http::fake([
            'http://scraper.test/api/v1/jobs/job-1' => Http::sequence()
                ->push(['Status' => 'working'])
                ->push(['Status' => 'ok']),
        ]);

        $tool = new CheckScraperJob($run);
        $working = (string) $tool->handle(new Request([]));

        $this->assertStringContainsString('working', $working);
        $this->assertSame(ProspectRunStatus::AwaitingScrape, $run->refresh()->status);

        $ok = (string) $tool->handle(new Request([]));

        $this->assertStringContainsString('ok', $ok);
        $this->assertSame(ProspectRunStatus::Running, $run->refresh()->status);
    }

    public function test_check_scraper_job_marks_the_run_failed_when_the_job_fails(): void
    {
        $run = $this->makeRun();
        $run->forceFill(['scraper_job_id' => 'job-1'])->save();

        Http::fake([
            'http://scraper.test/api/v1/jobs/job-1' => Http::response([
                'Status' => 'failed',
                'error' => 'rate limited',
            ]),
        ]);

        $result = (string) (new CheckScraperJob($run))->handle(new Request([]));

        $this->assertStringContainsString('failed', $result);
        $this->assertStringContainsString('rate limited', $result);
        $run->refresh();
        $this->assertSame(ProspectRunStatus::Failed, $run->status);
        $this->assertSame('rate limited', $run->error);
    }

    public function test_check_scraper_job_marks_the_run_failed_when_the_job_is_missing(): void
    {
        $run = $this->makeRun();
        $run->forceFill(['scraper_job_id' => 'job-missing'])->save();

        Http::fake([
            'http://scraper.test/api/v1/jobs/job-missing' => Http::response(['message' => 'not found'], 404),
        ]);

        try {
            (new CheckScraperJob($run))->handle(new Request([]));
            $this->fail('Expected ValidationException.');
        } catch (ValidationException) {
            $run->refresh();
            $this->assertSame(ProspectRunStatus::Failed, $run->status);
            $this->assertSame('Job não encontrado no scraper.', $run->error);
        }
    }

    public function test_schedule_scraper_check_dispatches_a_delayed_resume_job(): void
    {
        Queue::fake();
        $now = Carbon::parse('2026-12-14 10:00:00');
        $this->travelTo($now);

        $run = $this->makeRun();
        $run->forceFill(['scraper_job_id' => 'job-1', 'status' => ProspectRunStatus::AwaitingScrape])->save();

        $result = (string) (new ScheduleScraperCheck($run))->handle(new Request([]));

        $this->assertStringContainsString(
            ProspectRunService::CHECK_DELAY_MINUTES.' minutos',
            $result
        );

        $run->refresh();
        $this->assertSame(ProspectRunStatus::AwaitingScrape, $run->status);
        $this->assertNotNull($run->next_check_at);
        $this->assertTrue(
            $run->next_check_at->equalTo(
                $now->copy()->addMinutes(ProspectRunService::CHECK_DELAY_MINUTES)
            )
        );

        Queue::assertPushed(RunProspectAgentTurn::class, function (RunProspectAgentTurn $job) use ($run, $now): bool {
            return $job->run->is($run)
                && $job->delay instanceof Carbon
                && $job->delay->equalTo(
                    $now->copy()->addMinutes(ProspectRunService::CHECK_DELAY_MINUTES)
                );
        });
    }

    public function test_schedule_scraper_check_does_not_schedule_twice(): void
    {
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-12-14 10:00:00'));

        $run = $this->makeRun();
        $run->forceFill(['scraper_job_id' => 'job-1'])->save();

        $tool = new ScheduleScraperCheck($run);
        $tool->handle(new Request([]));
        $second = (string) $tool->handle(new Request([]));

        $this->assertStringContainsString('Já existe uma verificação agendada', $second);
        Queue::assertPushed(RunProspectAgentTurn::class, 1);
    }

    public function test_schedule_scraper_check_requires_a_scraper_job(): void
    {
        Queue::fake();
        $run = $this->makeRun();

        $this->expectException(ValidationException::class);

        (new ScheduleScraperCheck($run))->handle(new Request([]));
    }

    public function test_a_consumed_check_is_cleared_so_the_next_one_can_be_scheduled(): void
    {
        Queue::fake();

        $run = $this->makeRun();
        $run->forceFill([
            'scraper_job_id' => 'job-1',
            'status' => ProspectRunStatus::AwaitingScrape,
            // A hair in the future: exactly the state when a delayed check
            // executes on its own due time.
            'next_check_at' => now()->addSecond(),
        ])->save();

        Http::fake([
            'http://scraper.test/api/v1/jobs/job-1' => Http::response(['Status' => 'working']),
        ]);

        (new CheckScraperJob($run))->handle(new Request([]));

        $run->refresh();
        $this->assertSame(ProspectRunStatus::AwaitingScrape, $run->status);
        $this->assertNull($run->next_check_at);

        $result = (string) (new ScheduleScraperCheck($run))->handle(new Request([]));

        $this->assertStringContainsString('agendada', $result);
        $this->assertTrue($run->refresh()->next_check_at->isFuture());
        Queue::assertPushed(RunProspectAgentTurn::class);
    }

    public function test_start_scraper_job_requests_reviews_in_detailed_mode(): void
    {
        $run = $this->makeRun(['extra_reviews' => true, 'fast_mode' => false]);

        Http::fake([
            'http://scraper.test/api/v1/jobs' => Http::response(['id' => 'job-2'], 201),
        ]);

        (new StartScraperJob($run))->handle(new Request([
            'keywords' => ['odontológicas'],
            'lat' => '-26.9195567',
            'lon' => '-49.0658025',
        ]));

        Http::assertSent(fn (ClientRequest $request): bool => $request['extra_reviews'] === true
            && $request['fast_mode'] === false);
    }

    public function test_fast_mode_always_disables_extra_reviews(): void
    {
        $run = $this->makeRun(['extra_reviews' => true, 'fast_mode' => true]);

        Http::fake([
            'http://scraper.test/api/v1/jobs' => Http::response(['id' => 'job-3'], 201),
        ]);

        (new StartScraperJob($run))->handle(new Request([
            'keywords' => ['odontológicas'],
            'lat' => '-26.9195567',
            'lon' => '-49.0658025',
            'extra_reviews' => true,
        ]));

        Http::assertSent(fn (ClientRequest $request): bool => $request['extra_reviews'] === false
            && $request['fast_mode'] === true);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function makeRun(array $params = []): ProspectRun
    {
        $user = User::factory()->create();

        $run = ProspectRun::query()->create([
            'user_id' => $user->id,
            'city' => 'Blumenau, SC',
            'keywords' => ['odontológicas'],
            'params' => $params,
            'status' => ProspectRunStatus::Running,
        ]);

        $this->runId = $run->id;

        return $run;
    }

    private string $runId = '';
}
