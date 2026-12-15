<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Services\TavilyClient;
use App\Services\WebSearchException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Web search used by the lead enrichment agent to discover sites, reputation
 * and company signals beyond what the Google Maps scraper collected.
 */
class SearchWeb implements Tool
{
    public function description(): Stringable|string
    {
        return 'Busca na web (Tavily) por informações sobre o lead: site oficial, notícias, reputação, porte e sinais de necessidade. Use para complementar os dados do Google Maps e do site.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{query: string, count?: int|null} $data */
        $data = $request->validate([
            'query' => ['required', 'string', 'max:255'],
            'count' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        try {
            $results = app(TavilyClient::class)->search($data['query'], $data['count'] ?? 5);
        } catch (WebSearchException $exception) {
            throw ValidationException::withMessages(['query' => $exception->getMessage()]);
        }

        if ($results === []) {
            return 'Nenhum resultado encontrado para a busca.';
        }

        $lines = array_map(
            fn (array $result): string => "- [{$result['title']}]({$result['url']}): {$result['snippet']}",
            $results,
        );

        return implode("\n", $lines);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->required()->description(
                'Consulta em português, por exemplo "Clínica Sorriso Blumenau" ou "nome da empresa + cidade".',
            ),
            'count' => $schema->integer()->nullable()->min(1)->max(10)->description(
                'Quantidade máxima de resultados (padrão: 5).',
            ),
        ];
    }
}
