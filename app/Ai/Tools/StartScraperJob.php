<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\ProspectRun;
use App\Services\ScraperClient;
use App\Services\ScraperException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Submits a scrape job to the Google Maps scraper container using the
 * coordinates from GeocodeCity. The resulting job id is persisted on the
 * prospect run so later turns (and the other tools) never lose it.
 */
class StartScraperJob implements Tool
{
    public function __construct(public ProspectRun $run) {}

    public function description(): Stringable|string
    {
        return 'Cria um job de busca no scraper do Google Maps com palavras-chave, latitude e longitude (obtidas com GeocodeCity). Retorna o id do job. Chame apenas uma vez por processo.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{keywords: list<string>, lat: string, lon: string, depth?: int|null, email?: bool|null, fast_mode?: bool|null, extra_reviews?: bool|null, max_time?: int|null, lang?: string|null} $data */
        $data = $request->validate([
            'keywords' => ['required', 'array', 'min:1'],
            'keywords.*' => ['required', 'string'],
            'lat' => ['required', 'string'],
            'lon' => ['required', 'string'],
            'depth' => ['nullable', 'integer', 'min:1', 'max:50'],
            'email' => ['nullable', 'boolean'],
            'fast_mode' => ['nullable', 'boolean'],
            'extra_reviews' => ['nullable', 'boolean'],
            'max_time' => ['nullable', 'integer', 'min:30', 'max:3600'],
            'lang' => ['nullable', 'string', 'size:2'],
        ]);

        $this->run->refresh();

        if ($this->run->scraper_job_id !== null) {
            throw ValidationException::withMessages([
                'keywords' => "Já existe um job do scraper iniciado para este processo (id {$this->run->scraper_job_id}).",
            ]);
        }

        $params = $this->run->params ?? [];
        $keywords = $this->keywordsWithCity($data['keywords']);
        // Fast mode fetches results over HTTP without a browser, so it never
        // collects individual reviews: force the flag off instead of sending a
        // combination the scraper silently ignores.
        $fastMode = $data['fast_mode'] ?? $this->boolParam($params, 'fast_mode', false);

        $payload = [
            'name' => "prospect:{$this->run->id}",
            'keywords' => $keywords,
            'lang' => $data['lang'] ?? $this->stringParam($params, 'lang', 'pt'),
            'zoom' => 15,
            'lat' => trim($data['lat']),
            'lon' => trim($data['lon']),
            'fast_mode' => $fastMode,
            'radius' => 10000,
            'depth' => $data['depth'] ?? $this->intParam($params, 'depth', 5),
            'email' => $data['email'] ?? $this->boolParam($params, 'email', true),
            'extra_reviews' => $fastMode
                ? false
                : ($data['extra_reviews'] ?? $this->boolParam($params, 'extra_reviews', false)),
            'max_time' => $data['max_time'] ?? $this->intParam($params, 'max_time', 600),
        ];

        try {
            $jobId = app(ScraperClient::class)->createJob($payload);
        } catch (ScraperException $exception) {
            throw ValidationException::withMessages(['scraper' => $exception->getMessage()]);
        }

        $this->run->forceFill(['scraper_job_id' => $jobId])->save();

        return "Job criado no scraper com id {$jobId}. Chame CheckScraperJob para verificar o status.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'keywords' => $schema->array()->items($schema->string()->required())->min(1)->required()->description(
                'Palavras-chave/nichos da busca (ex.: ["clínicas odontológicas"]). A cidade é acrescentada automaticamente pela ferramenta.',
            ),
            'lat' => $schema->string()->required()->description('Latitude retornada por GeocodeCity (string).'),
            'lon' => $schema->string()->required()->description('Longitude retornada por GeocodeCity (string).'),
            'depth' => $schema->integer()->nullable()->description('Profundidade da busca (padrão: o parâmetro do processo).'),
            'email' => $schema->boolean()->nullable()->description('Extrair e-mails dos sites dos negócios (padrão: true).'),
            'fast_mode' => $schema->boolean()->nullable()->description('Modo rápido sem abrir o navegador (padrão: false).'),
            'extra_reviews' => $schema->boolean()->nullable()->description('Coletar reviews anônimas do Google no modo detalhado; ignorado quando fast_mode está ativo (padrão: false).'),
            'max_time' => $schema->integer()->nullable()->description('Tempo máximo do job em segundos (padrão: 600).'),
            'lang' => $schema->string()->nullable()->description('Código de idioma de 2 letras (padrão: pt).'),
        ];
    }

    /**
     * @param  list<string>  $keywords
     * @return list<string>
     */
    private function keywordsWithCity(array $keywords): array
    {
        $city = trim($this->run->city);
        $result = [];

        foreach ($keywords as $keyword) {
            $term = trim($keyword);

            if ($term === '') {
                continue;
            }

            if ($city !== '' && mb_stripos($term, $city) === false) {
                $term .= " em {$city}";
            }

            $result[] = $term;
        }

        if ($result === []) {
            throw ValidationException::withMessages(['keywords' => 'Informe ao menos uma palavra-chave válida.']);
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function intParam(array $params, string $key, int $default): int
    {
        return is_int($params[$key] ?? null) ? $params[$key] : $default;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function boolParam(array $params, string $key, bool $default): bool
    {
        return is_bool($params[$key] ?? null) ? $params[$key] : $default;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function stringParam(array $params, string $key, string $default): string
    {
        $value = $params[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
