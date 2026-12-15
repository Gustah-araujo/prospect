<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Thin client for the Tavily search API used by the lead enrichment agent.
 * Results are cached per query, so investigating two leads with the same
 * search never pays (or calls) twice.
 */
class TavilyClient
{
    /**
     * @return list<array{title: string, url: string, snippet: string}>
     */
    public function search(string $query, int $count = 5): array
    {
        $query = trim($query);
        $apiKey = config('services.tavily.api_key');

        if (! is_string($apiKey) || $apiKey === '') {
            throw new WebSearchException('A chave da API do Tavily (TAVILY_API_KEY) não está configurada.');
        }

        return Cache::remember(
            'tavily:search:'.sha1($query.'|'.$count),
            now()->addDay(),
            fn (): array => $this->request($query, $count, $apiKey),
        );
    }

    /**
     * @return list<array{title: string, url: string, snippet: string}>
     */
    private function request(string $query, int $count, string $apiKey): array
    {
        try {
            $response = Http::acceptJson()
                ->timeout($this->timeout())
                ->post($this->baseUrl().'/search', [
                    'api_key' => $apiKey,
                    'query' => $query,
                    'max_results' => max(1, min(10, $count)),
                    'search_depth' => 'basic',
                ]);
        } catch (ConnectionException $exception) {
            throw new WebSearchException("Não foi possível conectar ao Tavily: {$exception->getMessage()}");
        }

        if (! $response->successful()) {
            throw new WebSearchException('O Tavily retornou um erro ao executar a busca.');
        }

        return $this->normalizeResults($response->json('results'));
    }

    /**
     * @return list<array{title: string, url: string, snippet: string}>
     */
    private function normalizeResults(mixed $results): array
    {
        if (! is_array($results)) {
            return [];
        }

        $normalized = [];

        foreach ($results as $item) {
            $normalized[] = $this->normalizeResult($item);
        }

        return array_values(array_filter($normalized));
    }

    /**
     * @return array{title: string, url: string, snippet: string}|null
     */
    private function normalizeResult(mixed $item): ?array
    {
        if (! is_array($item)) {
            return null;
        }

        $url = $item['url'] ?? null;

        if (! is_string($url) || $url === '') {
            return null;
        }

        $snippet = $item['content'] ?? ($item['snippet'] ?? null);

        return [
            'title' => is_string($item['title'] ?? null) ? $item['title'] : '',
            'url' => $url,
            'snippet' => is_string($snippet) ? $snippet : '',
        ];
    }

    private function baseUrl(): string
    {
        $value = config('services.tavily.base_url', 'https://api.tavily.com');

        return is_string($value) && $value !== '' ? rtrim($value, '/') : 'https://api.tavily.com';
    }

    private function timeout(): int
    {
        $value = config('services.tavily.timeout', 20);

        return is_numeric($value) ? (int) $value : 20;
    }
}
