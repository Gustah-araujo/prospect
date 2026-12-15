<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Reads a public URL through the Jina Reader (`r.jina.ai`), which renders
 * JavaScript-heavy pages and returns clean markdown. Results are cached per
 * URL so repeated investigations of the same site are free.
 */
class JinaReaderClient
{
    /**
     * Hard ceiling on the returned text, on top of the provider's own token
     * budget — keeps one pathological page from flooding the model context.
     */
    private const MAX_CHARS = 60000;

    public function read(string $url): string
    {
        $url = trim($url);

        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            throw new UrlFetchException('A URL informada é inválida.');
        }

        return Cache::remember(
            'jina:reader:'.sha1($url),
            now()->addDay(),
            fn (): string => $this->request($url),
        );
    }

    private function request(string $url): string
    {
        $headers = [
            'X-Return-Format' => 'markdown',
            'X-Max-Tokens' => (string) $this->maxTokens(),
        ];

        $apiKey = config('services.jina.api_key');

        if (is_string($apiKey) && $apiKey !== '') {
            $headers['Authorization'] = 'Bearer '.$apiKey;
        }

        try {
            $response = Http::withHeaders($headers)
                ->timeout($this->timeout())
                ->get($this->readerUrl().'/'.$url);
        } catch (ConnectionException $exception) {
            throw new UrlFetchException("Não foi possível conectar ao Jina Reader: {$exception->getMessage()}");
        }

        if (! $response->successful()) {
            throw new UrlFetchException("Não foi possível ler a página (HTTP {$response->status()}).");
        }

        $body = $response->body();

        return mb_substr($body, 0, self::MAX_CHARS);
    }

    private function readerUrl(): string
    {
        $value = config('services.jina.reader_url', 'https://r.jina.ai');

        return is_string($value) && $value !== '' ? rtrim($value, '/') : 'https://r.jina.ai';
    }

    private function timeout(): int
    {
        $value = config('services.jina.timeout', 30);

        return is_numeric($value) ? (int) $value : 30;
    }

    private function maxTokens(): int
    {
        $value = config('services.jina.max_tokens', 8000);

        return is_numeric($value) ? (int) $value : 8000;
    }
}
