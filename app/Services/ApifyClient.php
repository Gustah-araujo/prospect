<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Thin client for the Apify REST API used by the lead enrichment agent.
 * Actors run synchronously and their dataset items are returned in one call,
 * capped by a per-run charge limit and cached so investigating two leads with
 * the same lookup never pays (or calls) twice.
 */
class ApifyClient
{
    /**
     * Hard ceiling on returned items, regardless of the Actor's own pricing.
     */
    private const MAX_ITEMS = 20;

    /**
     * The synchronous endpoint refuses runs longer than 300 seconds, and the
     * enrichment job itself has a 300 second budget — keep a safety margin.
     */
    private const MAX_RUN_TIMEOUT = 270;

    /**
     * @param  array<string, mixed>  $input
     * @return list<array<string, mixed>>
     */
    public function run(string $actor, array $input, int $limit = 5): array
    {
        $actor = str_replace('/', '~', trim($actor));
        $limit = max(1, min(self::MAX_ITEMS, $limit));
        $apiKey = $this->apiKey();

        return Cache::remember(
            'apify:run:'.sha1($actor.'|'.$limit.'|'.(string) json_encode($input)),
            now()->addMinutes($this->cacheMinutes()),
            fn (): array => $this->request($actor, $input, $limit, $apiKey),
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<array<string, mixed>>
     */
    private function request(string $actor, array $input, int $limit, string $apiKey): array
    {
        $runTimeout = min($this->timeout(), self::MAX_RUN_TIMEOUT);

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->timeout($runTimeout + 15)
                ->post($this->endpoint($actor, $limit, $runTimeout), $input);
        } catch (ConnectionException $exception) {
            throw new ApifyException("Não foi possível conectar ao Apify: {$exception->getMessage()}");
        }

        $this->assertSuccessful($response);

        return $this->normalize($response->json());
    }

    private function endpoint(string $actor, int $limit, int $runTimeout): string
    {
        $query = http_build_query([
            'timeout' => $runTimeout,
            'maxTotalChargeUsd' => $this->maxCharge(),
            'format' => 'json',
            'clean' => '1',
            'limit' => $limit,
        ]);

        return $this->baseUrl()."/v2/actors/{$actor}/run-sync-get-dataset-items?{$query}";
    }

    /**
     * @throws ApifyException
     */
    private function assertSuccessful(Response $response): void
    {
        $status = $response->status();

        if ($response->successful()) {
            return;
        }

        $message = match ($status) {
            401, 403 => 'O token do Apify é inválido ou não tem permissão para este Actor.',
            402 => 'O Apify recusou a consulta: saldo ou limite da conta insuficiente.',
            408 => 'O Apify excedeu o tempo limite da consulta.',
            429 => 'O Apify atingiu o limite de requisições; tente novamente mais tarde.',
            default => $this->errorMessage($response),
        };

        throw new ApifyException($message);
    }

    private function errorMessage(Response $response): string
    {
        $detail = $response->json('error.message');

        if (is_string($detail) && trim($detail) !== '') {
            return 'O Apify retornou um erro: '.$detail;
        }

        return "O Apify retornou um erro ao executar a consulta (HTTP {$response->status()}).";
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normalize(mixed $body): array
    {
        $items = is_array($body) && isset($body['items']) && is_array($body['items'])
            ? $body['items']
            : $body;

        if (! is_array($items) || $items === [] || ! array_is_list($items)) {
            return [];
        }

        $normalized = [];

        foreach ($items as $item) {
            if (is_array($item)) {
                $normalized[] = $this->stringKeys($item);
            }
        }

        return $normalized;
    }

    /**
     * @param  array<mixed, mixed>  $item
     * @return array<string, mixed>
     */
    private function stringKeys(array $item): array
    {
        $result = [];

        foreach ($item as $key => $value) {
            if (is_string($key)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    private function apiKey(): string
    {
        $key = config('services.apify.api_key');

        if (! is_string($key) || $key === '') {
            throw new ApifyException('A chave da API do Apify (APIFY_API_KEY) não está configurada.');
        }

        return $key;
    }

    private function baseUrl(): string
    {
        $value = config('services.apify.base_url', 'https://api.apify.com');

        return is_string($value) && $value !== '' ? rtrim($value, '/') : 'https://api.apify.com';
    }

    private function timeout(): int
    {
        $value = config('services.apify.timeout', 180);

        return is_numeric($value) ? (int) $value : 180;
    }

    private function cacheMinutes(): int
    {
        $value = config('services.apify.cache_minutes', 1440);

        return is_numeric($value) && (int) $value > 0 ? (int) $value : 1440;
    }

    private function maxCharge(): float
    {
        $value = config('services.apify.max_total_charge_usd', 0.25);

        return is_numeric($value) && (float) $value > 0 ? (float) $value : 0.25;
    }
}
