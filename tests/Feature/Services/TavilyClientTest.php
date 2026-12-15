<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Services\TavilyClient;
use App\Services\WebSearchException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TavilyClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.tavily.api_key' => 'test-key',
            'services.tavily.base_url' => 'http://tavily.test',
        ]);
    }

    public function test_it_posts_the_search_payload_and_normalizes_results(): void
    {
        Http::fake([
            'http://tavily.test/search' => Http::response([
                'results' => [
                    ['title' => 'Clínica Sorriso', 'url' => 'https://clinicasorriso.com.br', 'content' => 'Odontologia em Blumenau.'],
                    ['title' => 'Sem URL', 'content' => 'deve ser ignorado'],
                ],
            ], 200),
        ]);

        $results = app(TavilyClient::class)->search('clinica sorriso blumenau', 5);

        $this->assertSame([
            ['title' => 'Clínica Sorriso', 'url' => 'https://clinicasorriso.com.br', 'snippet' => 'Odontologia em Blumenau.'],
        ], $results);

        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://tavily.test/search'
            && $request->method() === 'POST'
            && $request['api_key'] === 'test-key'
            && $request['query'] === 'clinica sorriso blumenau'
            && $request['max_results'] === 5
            && $request['search_depth'] === 'basic');
    }

    public function test_identical_searches_hit_the_cache_instead_of_the_provider(): void
    {
        Http::fake([
            'http://tavily.test/search' => Http::response(['results' => []], 200),
        ]);

        app(TavilyClient::class)->search('mesma busca');
        app(TavilyClient::class)->search('mesma busca');

        Http::assertSentCount(1);
    }

    public function test_missing_credentials_raise_a_web_search_exception(): void
    {
        config(['services.tavily.api_key' => null]);

        $this->expectException(WebSearchException::class);

        app(TavilyClient::class)->search('qualquer coisa');
    }

    public function test_unsuccessful_responses_raise_a_web_search_exception(): void
    {
        Http::fake([
            'http://tavily.test/search' => Http::response(['message' => 'quota'], 429),
        ]);

        $this->expectException(WebSearchException::class);

        app(TavilyClient::class)->search('busca');
    }
}
