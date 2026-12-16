<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Thin HTTP client for the Evolution API (WhatsApp). Mirrors ScraperClient:
 * the public `base_url` may not resolve from inside the PHP container
 * (*.localhost -> 127.0.0.1), so the opt-in `resolve_url` is used for the
 * connection while the public Host header is preserved.
 *
 * Every request carries the global `apikey`. `fake` mode (E2E) never leaves
 * the process: it answers with a deterministic QR code and an in-memory
 * connection state, and records sent messages and webhooks in memory too.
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
     * Envios do fake, na ordem em que aconteceram (instance/number/text e,
     * quando configurado, o delay em ms).
     *
     * @var array<int, array{instance: string, number: string, text: string, delay?: int}>
     */
    private static array $fakeSent = [];

    /**
     * Webhooks configurados pelo fake, por instância.
     *
     * @var array<string, array<string, mixed>>
     */
    private static array $fakeWebhooks = [];

    /**
     * Per-process prefix for the fake message keys. `queue:listen` spawns a
     * fresh worker per job, so a process-local counter alone would repeat
     * `fake-key-1` across jobs and collide on the unique `message_key`.
     */
    private static ?string $fakePrefix = null;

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
     * Envia uma mensagem de texto pelo número da instância. `$delayMs` (delay
     * humanizado da Evolution, em milissegundos) só é enviado quando definido.
     *
     * @return array<string, mixed>
     */
    public function sendText(string $instanceName, string $number, string $text, ?int $delayMs = null): array
    {
        if ($this->fake()) {
            $record = ['instance' => $instanceName, 'number' => $number, 'text' => $text];

            if ($delayMs !== null) {
                $record['delay'] = $delayMs;
            }

            self::$fakeSent[] = $record;

            return [
                'key' => ['id' => self::fakeKey()],
                'status' => 'sent',
            ];
        }

        $payload = ['number' => $number, 'text' => $text];

        if ($delayMs !== null) {
            $payload['delay'] = $delayMs;
        }

        return $this->send('post', "/message/sendText/{$instanceName}", $payload);
    }

    /**
     * Configura o webhook da instância: para quais eventos a Evolution chama
     * a URL (e com quais headers).
     *
     * @param  array<int, string>  $events
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    public function setWebhook(string $instanceName, string $url, array $events, bool $enabled = true, array $headers = []): array
    {
        if ($this->fake()) {
            self::$fakeWebhooks[$instanceName] = $this->webhookPayload($url, $events, $enabled, $headers);

            return self::$fakeWebhooks[$instanceName];
        }

        return $this->send('post', "/webhook/set/{$instanceName}", $this->webhookPayload($url, $events, $enabled, $headers));
    }

    /**
     * Webhook configurado na instância, ou null quando a Evolution não devolve
     * configuração (corpo vazio) para ela.
     *
     * @return array<string, mixed>|null
     */
    public function getWebhook(string $instanceName): ?array
    {
        if ($this->fake()) {
            return self::$fakeWebhooks[$instanceName] ?? null;
        }

        /** @var array<string, mixed>|null $json */
        $json = $this->perform('get', "/webhook/find/{$instanceName}")->json();

        return is_array($json) && $json !== [] ? $json : null;
    }

    /**
     * Teste/E2E: força o estado de uma instância fake.
     */
    public static function fakeSetState(string $instanceName, string $state): void
    {
        self::$fakeStates[$instanceName] = $state;
    }

    /**
     * Teste/E2E: envios registrados pelo fake (instance/number/text), na ordem.
     *
     * @return array<int, array{instance: string, number: string, text: string, delay?: int}>
     */
    public static function fakeSentMessages(): array
    {
        return self::$fakeSent;
    }

    /**
     * Teste/E2E: webhook configurado pelo fake para a instância, ou null.
     *
     * @return array<string, mixed>|null
     */
    public static function fakeWebhook(string $instanceName): ?array
    {
        return self::$fakeWebhooks[$instanceName] ?? null;
    }

    /**
     * Teste/E2E: limpa todo o estado do fake (instâncias, envios e webhooks).
     */
    public static function fakeReset(): void
    {
        self::$fakeStates = [];
        self::$fakeSent = [];
        self::$fakeWebhooks = [];
    }

    /**
     * Chave única por processo + contador local: evita colisão entre jobs
     * (cada `queue:work --once` é um processo novo) mantendo a ordem.
     */
    private static function fakeKey(): string
    {
        self::$fakePrefix ??= 'fake-'.substr((string) Str::uuid(), -8);

        return self::$fakePrefix.'-'.count(self::$fakeSent);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<array-key, mixed>
     */
    private function send(string $method, string $path, array $payload = []): array
    {
        $json = $this->perform($method, $path, $payload)->json();

        if (! is_array($json)) {
            throw new EvolutionException('A Evolution API retornou uma resposta inesperada.');
        }

        return $json;
    }

    /**
     * Executa a request e traduz falha de conexão e respostas não-2xx em
     * EvolutionException. O parse do corpo fica a cargo de quem chama.
     *
     * @param  array<string, mixed>  $payload
     */
    private function perform(string $method, string $path, array $payload = []): Response
    {
        try {
            $response = $this->request()->{$method}($this->url($path), $payload);
        } catch (ConnectionException $exception) {
            throw $this->connectionFailed($exception);
        }

        if (! $response->successful()) {
            throw new EvolutionException($this->errorMessage($response, 'Falha na comunicação com a Evolution API.'));
        }

        return $response;
    }

    /**
     * Corpo de `webhook/set`. É também o formato que a Evolution devolve em
     * `webhook/find`, então o fake guarda e responde o mesmo shape.
     *
     * @param  array<int, string>  $events
     * @param  array<string, string>  $headers
     * @return array<string, array{url: string, enabled: bool, events: array<int, string>, headers: array<string, string>}>
     */
    private function webhookPayload(string $url, array $events, bool $enabled, array $headers): array
    {
        return [
            'webhook' => [
                'url' => $url,
                'enabled' => $enabled,
                'events' => $events,
                'headers' => $headers,
            ],
        ];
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
