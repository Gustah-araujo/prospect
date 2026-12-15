<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Services\JinaReaderClient;
use App\Services\UrlFetchException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JinaReaderClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.jina.reader_url' => 'http://jina.test',
            'services.jina.api_key' => null,
            'services.jina.max_tokens' => 8000,
        ]);
    }

    public function test_it_reads_a_page_as_markdown_with_the_reader_headers(): void
    {
        Http::fake([
            'http://jina.test/https://clinicasorriso.com.br' => Http::response("# Clínica Sorriso\n\nOdontologia.", 200),
        ]);

        $content = app(JinaReaderClient::class)->read('https://clinicasorriso.com.br');

        $this->assertStringContainsString('# Clínica Sorriso', $content);

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://jina.test/https://clinicasorriso.com.br'
            && $request->method() === 'GET'
            && $request->hasHeader('X-Return-Format')
            && $request->header('X-Return-Format')[0] === 'markdown'
            && $request->header('X-Max-Tokens')[0] === '8000');
    }

    public function test_an_api_key_is_sent_as_a_bearer_token(): void
    {
        config(['services.jina.api_key' => 'jina-key']);

        Http::fake([
            'http://jina.test/https://example.com' => Http::response('ok', 200),
        ]);

        app(JinaReaderClient::class)->read('https://example.com');

        Http::assertSent(fn (ClientRequest $request): bool => $request->header('Authorization')[0] === 'Bearer jina-key');
    }

    public function test_repeated_reads_are_cached(): void
    {
        Http::fake([
            'http://jina.test/https://example.com' => Http::response('ok', 200),
        ]);

        app(JinaReaderClient::class)->read('https://example.com');
        app(JinaReaderClient::class)->read('https://example.com');

        Http::assertSentCount(1);
    }

    public function test_invalid_urls_are_rejected_before_any_request(): void
    {
        Http::fake();

        $this->expectException(UrlFetchException::class);

        try {
            app(JinaReaderClient::class)->read('não é url');
        } finally {
            Http::assertNothingSent();
        }
    }

    public function test_unsuccessful_responses_raise_a_url_fetch_exception(): void
    {
        Http::fake([
            'http://jina.test/https://example.com' => Http::response('erro', 500),
        ]);

        $this->expectException(UrlFetchException::class);

        app(JinaReaderClient::class)->read('https://example.com');
    }
}
