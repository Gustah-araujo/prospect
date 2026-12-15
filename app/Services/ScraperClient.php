<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin HTTP client for the Google Maps scraper container REST API.
 * The scraper is reached exclusively through the URL in
 * `config('services.scraper.base_url')` — no auth, no container coupling.
 */
class ScraperClient
{
    /**
     * Submit a scrape job and return the scraper job id.
     *
     * @param  array<string, mixed>  $payload
     */
    public function createJob(array $payload): string
    {
        try {
            $response = $this->request()->post($this->url('/api/v1/jobs'), $payload);
        } catch (ConnectionException $exception) {
            throw $this->connectionFailed($exception);
        }

        if (! $response->successful()) {
            throw new ScraperException($this->errorMessage($response, 'Não foi possível criar o job no scraper.'), $response->status());
        }

        $id = $response->json('id');

        if (! is_string($id) || $id === '') {
            throw new ScraperException('O scraper não retornou o id do job.');
        }

        return $id;
    }

    /**
     * Fetch a job status, normalized to `pending|working|ok|failed`.
     *
     * @return array{id: string, status: string, error: string}
     */
    public function getJob(string $jobId): array
    {
        try {
            $response = $this->request()->get($this->url("/api/v1/jobs/{$jobId}"));
        } catch (ConnectionException $exception) {
            throw $this->connectionFailed($exception);
        }

        if ($response->status() === 404) {
            throw new ScraperException('Job não encontrado no scraper.', 404);
        }

        if (! $response->successful()) {
            throw new ScraperException($this->errorMessage($response, 'Falha ao consultar o job no scraper.'), $response->status());
        }

        $status = $response->json('Status');

        if (! is_string($status) || $status === '') {
            throw new ScraperException('O scraper retornou um status inválido.');
        }

        $error = $response->json('error');

        return [
            'id' => $jobId,
            'status' => strtolower($status),
            'error' => is_string($error) ? $error : '',
        ];
    }

    /**
     * Download the job result CSV as a raw string.
     */
    public function downloadCsv(string $jobId): string
    {
        try {
            $response = $this->request()->get($this->url("/api/v1/jobs/{$jobId}/download"));
        } catch (ConnectionException $exception) {
            throw $this->connectionFailed($exception);
        }

        if (! $response->successful()) {
            throw new ScraperException($this->errorMessage($response, 'Falha ao baixar o CSV do scraper.'), $response->status());
        }

        return $response->body();
    }

    /**
     * Delete a job (and its results) from the scraper.
     */
    public function deleteJob(string $jobId): void
    {
        try {
            $response = $this->request()->delete($this->url("/api/v1/jobs/{$jobId}"));
        } catch (ConnectionException $exception) {
            throw $this->connectionFailed($exception);
        }

        if (! $response->successful() && $response->status() !== 404) {
            throw new ScraperException($this->errorMessage($response, 'Falha ao apagar o job no scraper.'), $response->status());
        }
    }

    private function request(): PendingRequest
    {
        return Http::acceptJson()->timeout($this->timeout());
    }

    private function url(string $path): string
    {
        return rtrim($this->baseUrl(), '/').$path;
    }

    private function baseUrl(): string
    {
        $value = config('services.scraper.base_url');

        return is_string($value) && $value !== '' ? $value : 'http://gmaps.localhost';
    }

    private function timeout(): int
    {
        $value = config('services.scraper.timeout', 30);

        if (is_int($value)) {
            return $value;
        }

        return is_numeric($value) ? (int) $value : 30;
    }

    private function connectionFailed(ConnectionException $exception): ScraperException
    {
        return new ScraperException(
            "Não foi possível conectar ao scraper em {$this->baseUrl()}: {$exception->getMessage()}",
        );
    }

    private function errorMessage(Response $response, string $fallback): string
    {
        $message = $response->json('message');

        if (is_string($message) && trim($message) !== '') {
            return $message;
        }

        return $fallback;
    }
}
