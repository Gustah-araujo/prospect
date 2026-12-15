<?php

declare(strict_types=1);

namespace Tests\Feature\Prospect;

use App\Services\ScraperClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ScraperClientConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_job_uses_base_url_when_resolve_is_not_configured(): void
    {
        config([
            'services.scraper.base_url' => 'http://scraper.test',
            'services.scraper.resolve_url' => null,
        ]);

        Http::fake([
            'http://scraper.test/*' => Http::response(['id' => 'job-1'], 201),
        ]);

        $this->assertSame('job-1', app(ScraperClient::class)->createJob(['keywords' => ['oficinas']]));

        Http::assertSent(function (ClientRequest $request): bool {
            return $request->url() === 'http://scraper.test/api/v1/jobs';
        });
    }

    public function test_create_job_connects_through_resolve_url_and_keeps_the_public_host(): void
    {
        config([
            'services.scraper.base_url' => 'http://gmaps.localhost',
            'services.scraper.resolve_url' => 'http://nginx',
        ]);

        Http::fake([
            'http://nginx/*' => Http::response(['id' => 'job-1'], 201),
        ]);

        $this->assertSame('job-1', app(ScraperClient::class)->createJob(['keywords' => ['oficinas']]));

        Http::assertSent(function (ClientRequest $request): bool {
            return $request->url() === 'http://nginx/api/v1/jobs'
                && $request->header('Host') === ['gmaps.localhost'];
        });
    }

    public function test_get_job_connects_through_resolve_url_and_keeps_the_public_host(): void
    {
        config([
            'services.scraper.base_url' => 'http://gmaps.localhost',
            'services.scraper.resolve_url' => 'http://nginx',
        ]);

        Http::fake([
            'http://nginx/*' => Http::response(['Status' => 'ok'], 200),
        ]);

        $job = app(ScraperClient::class)->getJob('job-1');

        $this->assertSame('ok', $job['status']);

        Http::assertSent(function (ClientRequest $request): bool {
            return $request->url() === 'http://nginx/api/v1/jobs/job-1'
                && $request->header('Host') === ['gmaps.localhost'];
        });
    }
}
