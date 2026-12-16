<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Thin HTTP client for the Evolution API (WhatsApp). Mirrors ScraperClient:
 * the public `base_url` may not resolve from inside the PHP container
 * (*.localhost -> 127.0.0.1), so the opt-in `resolve_url` is used for the
 * connection while the public Host header is preserved.
 *
 * Every request carries the global `apikey`. `fake` mode (E2E) never leaves
 * the process: it answers with a deterministic QR code and an in-memory
 * connection state.
 */
class EvolutionClient
{
    /**
     * QR fake: 1x1 transparent PNG (data URI) — suficiente para a UI em E2E.
     */
    private const FAKE_QR = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /**
     * @var array<string, string>
     */
    private static array $fakeStates = [];

    /**
     * Cria a instância na Evolution. `integration` é o valor que a API espera
     * (ex.: WHATSAPP-BAILEYS).
     *
     * @return array<string, mixed>
     */
    public function createInstance(string $instanceName, string $integration = 'WHATSAPP-BAILEYS'): array
    {
        if ($this->fake()) {
            self::$fakeStates[$instanceName] = 'connecting';

            return [
                'instance' => ['instanceName' => $instanceName, 'status' => 'connecting'],
                'hash' => 'fake-hash',
            ];
        }

        $response = $this->send('post', '/instance/create', [
            'instanceName' => $instanceName,
            'integration' => $integration,
            'qrcode' => true,
        ]);

        return $response;
    }

    /**
     * Gera (ou devolve) o QR code da instância.
     *
     * @return array<string, mixed>
     */
    public function connectInstance(string $instanceName): array
    {
        if ($this->fake()) {
            return [
                'instance' => ['instanceName' => $instanceName, 'status' => self::$fakeStates[$instanceName] ?? 'connecting'],
                'qrcode' => ['base64' => self::FAKE_QR],
            ];
        }

        return $this->send('get', "/instance/connect/{$instanceName}");
    }

    /**
     * QR code (data URI) da instância, ou null quando a API não devolve um.
     */
    public function qrCode(string $instanceName): ?string
    {
        $response = $this->connectInstance($instanceName);

        // `connect` devolve o QR na raiz; `create` devolve sob `qrcode`.
        $qrcode = $response['qrcode'] ?? null;
        $base64 = is_array($qrcode) ? ($qrcode['base64'] ?? null) : null;

        if ($base64 === null) {
            $base64 = $response['base64'] ?? null;
        }

        return is_string($base64) && $base64 !== '' ? $base64 : null;
    }

    /**
     * Estado da conexão: `open`, `connecting`, `close` ou null quando a
     * instância não existe na Evolution.
     */
    public function connectionState(string $instanceName): ?string
    {
        if ($this->fake()) {
            return self::$fakeStates[$instanceName] ?? 'connecting';
        }

        $response = $this->send('get', "/instance/connectionState/{$instanceName}");
        $instance = $response['instance'] ?? null;
        $state = is_array($instance) ? ($instance['state'] ?? null) : null;

        return is_string($state) ? $state : null;
    }

    /**
     * Detalhes da instância (número conectado, estado) ou null se não existe.
     *
     * @return array<string, mixed>|null
     */
    public function fetchInstance(string $instanceName): ?array
    {
        if ($this->fake()) {
            if (($this->connectionState($instanceName) ?? null) !== 'open') {
                return null;
            }

            return [
                'name' => $instanceName,
                'connectionStatus' => 'open',
                'number' => '5547992071071',
                'integration' => 'WHATSAPP-BAILEYS',
            ];
        }

        $instances = $this->send('get', '/instance/fetchInstances');

        foreach ($instances as $instance) {
            if (is_array($instance) && ($instance['name'] ?? null) === $instanceName) {
                return $instance;
            }
        }

        return null;
    }

    /**
     * Desconecta a instância (mantém o registro na Evolution).
     */
    public function logoutInstance(string $instanceName): void
    {
        if ($this->fake()) {
            self::$fakeStates[$instanceName] = 'close';

            return;
        }

        $this->send('delete', "/instance/logout/{$instanceName}");
    }

    /**
     * Remove a instância da Evolution.
     */
    public function deleteInstance(string $instanceName): void
    {
        if ($this->fake()) {
            unset(self::$fakeStates[$instanceName]);

            return;
        }

        $this->send('delete', "/instance/delete/{$instanceName}");
    }

    /**
     * Teste/E2E: força o estado de uma instância fake.
     */
    public static function fakeSetState(string $instanceName, string $state): void
    {
        self::$fakeStates[$instanceName] = $state;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<array-key, mixed>
     */
    private function send(string $method, string $path, array $payload = []): array
    {
        try {
            $response = $this->request()->{$method}($this->url($path), $payload);
        } catch (ConnectionException $exception) {
            throw $this->connectionFailed($exception);
        }

        if (! $response->successful()) {
            throw new EvolutionException($this->errorMessage($response, 'Falha na comunicação com a Evolution API.'));
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new EvolutionException('A Evolution API retornou uma resposta inesperada.');
        }

        return $json;
    }

    private function request(): PendingRequest
    {
        $request = Http::acceptJson()
            ->timeout($this->timeout())
            ->withHeaders(['apikey' => $this->apiKey()]);

        $resolve = $this->resolve();

        if ($resolve !== null) {
            return $request
                ->baseUrl($resolve['url'])
                ->withHeaders(['Host' => $resolve['host']]);
        }

        return $request;
    }

    private function url(string $path): string
    {
        if ($this->resolve() !== null) {
            return $path;
        }

        return rtrim($this->baseUrl(), '/').$path;
    }

    /**
     * Opt-in connection override used when the public host cannot be resolved
     * from inside the PHP container (e.g. *.localhost points to 127.0.0.1).
     *
     * @return array{url: string, host: string}|null
     */
    private function resolve(): ?array
    {
        $url = config('services.evolution.resolve_url');
        $host = parse_url($this->baseUrl(), PHP_URL_HOST);
        $port = parse_url($this->baseUrl(), PHP_URL_PORT);

        if (! is_string($url) || $url === '' || ! is_string($host) || $host === '') {
            return null;
        }

        return [
            'url' => $url,
            'host' => is_int($port) ? "{$host}:{$port}" : $host,
        ];
    }

    private function baseUrl(): string
    {
        $value = config('services.evolution.base_url');

        return is_string($value) && $value !== '' ? $value : 'http://evolution.localhost';
    }

    private function apiKey(): string
    {
        $value = config('services.evolution.api_key');

        return is_string($value) ? $value : '';
    }

    private function timeout(): int
    {
        $value = config('services.evolution.timeout', 30);

        if (is_int($value)) {
            return $value;
        }

        return is_numeric($value) ? (int) $value : 30;
    }

    private function fake(): bool
    {
        return (bool) config('services.evolution.fake', false);
    }

    private function connectionUrl(): string
    {
        return $this->resolve()['url'] ?? $this->baseUrl();
    }

    private function connectionFailed(ConnectionException $exception): EvolutionException
    {
        return new EvolutionException(
            "Não foi possível conectar à Evolution API em {$this->connectionUrl()}: {$exception->getMessage()}",
        );
    }

    private function errorMessage(Response $response, string $fallback): string
    {
        $message = $response->json('message');

        if (is_string($message) && trim($message) !== '') {
            return $message;
        }

        $error = $response->json('response.message');

        if (is_string($error) && trim($error) !== '') {
            return $error;
        }

        return $fallback;
    }
}
