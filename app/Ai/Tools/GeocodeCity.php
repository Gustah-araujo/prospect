<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\ProspectRun;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;
use Throwable;

/**
 * Resolves a city name into latitude/longitude through Nominatim (OpenStreetMap).
 * Results are cached by normalized city name in the application cache, so the
 * agent (and any later run) never calls Nominatim twice for the same city.
 */
class GeocodeCity implements Tool
{
    public function __construct(public ProspectRun $run) {}

    public function description(): Stringable|string
    {
        return 'Obtém latitude e longitude de uma cidade/região usando o Nominatim (OpenStreetMap). Use antes de iniciar a busca no Google Maps; o resultado fica em cache para não repetir chamadas para a mesma cidade.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{city: string} $data */
        $data = $request->validate([
            'city' => ['required', 'string', 'max:255'],
        ]);

        $city = trim($data['city']);
        $cached = $this->coordinatePair(Cache::get($this->cacheKey($city)));
        $coordinates = $cached ?? $this->lookup($city);

        if ($cached === null) {
            Cache::forever($this->cacheKey($city), $coordinates);
        }

        $this->run->forceFill([
            'lat' => $coordinates['lat'],
            'lon' => $coordinates['lon'],
        ])->save();

        return "Coordenadas de {$city}: lat={$coordinates['lat']}, lon={$coordinates['lon']}.";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'city' => $schema->string()->required()->description(
                'Nome da cidade/região, por exemplo "Blumenau, SC".',
            ),
        ];
    }

    /**
     * @return array{lat: string, lon: string}
     */
    private function lookup(string $city): array
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => $this->configString(
                    'services.nominatim.user_agent',
                    'Prospect/1.0 (lead prospecting agent)',
                ),
            ])
                ->timeout($this->configInt('services.nominatim.timeout', 15))
                ->get(
                    $this->configString('services.nominatim.url', 'https://nominatim.openstreetmap.org/search'),
                    [
                        'format' => 'json',
                        'limit' => 1,
                        'q' => $city,
                        // O Nominatim retorna o primeiro resultado global: sem a
                        // restrição, "Joinville" resolve para a comuna francesa
                        // (48.44, 5.14) em vez de Joinville/SC. O Prospect é
                        // pt-BR, então fixamos o país.
                        'countrycodes' => 'br',
                    ],
                );
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'city' => "Não foi possível consultar o Nominatim: {$exception->getMessage()}",
            ]);
        }

        return $this->parseResponse($response, $city);
    }

    /**
     * @return array{lat: string, lon: string}
     */
    private function parseResponse(Response $response, string $city): array
    {
        if (! $response->successful()) {
            throw ValidationException::withMessages([
                'city' => 'O Nominatim retornou um erro ao geocodificar a cidade.',
            ]);
        }

        $results = $response->json();

        if (! is_array($results) || ! isset($results[0]) || ! is_array($results[0])) {
            throw ValidationException::withMessages([
                'city' => "Cidade não encontrada no Nominatim: {$city}.",
            ]);
        }

        $lat = $results[0]['lat'] ?? null;
        $lon = $results[0]['lon'] ?? null;

        if ((! is_string($lat) && ! is_numeric($lat)) || (! is_string($lon) && ! is_numeric($lon))) {
            throw ValidationException::withMessages([
                'city' => 'O Nominatim retornou coordenadas inválidas para essa cidade.',
            ]);
        }

        return ['lat' => (string) $lat, 'lon' => (string) $lon];
    }

    private function cacheKey(string $city): string
    {
        $normalized = preg_replace('/\s+/u', ' ', mb_strtolower(trim($city))) ?? mb_strtolower(trim($city));

        return 'geocode:city:'.sha1($normalized);
    }

    /**
     * @return array{lat: string, lon: string}|null
     */
    private function coordinatePair(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $lat = $value['lat'] ?? null;
        $lon = $value['lon'] ?? null;

        if (! is_string($lat) || ! is_string($lon)) {
            return null;
        }

        return ['lat' => $lat, 'lon' => $lon];
    }

    private function configString(string $key, string $default): string
    {
        $value = config($key);

        return is_string($value) && $value !== '' ? $value : $default;
    }

    private function configInt(string $key, int $default): int
    {
        $value = config($key);

        return is_int($value) ? $value : $default;
    }
}
