<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Services\JinaReaderClient;
use App\Services\UrlFetchException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Reads a public page (Jina Reader) and returns clean markdown — the primary
 * source of the lead's own website during enrichment.
 */
class FetchUrl implements Tool
{
    public function description(): Stringable|string
    {
        return 'Lê o conteúdo de uma URL pública (site do lead, página de contato, notícia) e devolve o texto em markdown. Use para investigar o site antes de julgar o lead.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{url: string} $data */
        $data = $request->validate([
            'url' => ['required', 'string', 'url', 'max:2000'],
        ]);

        try {
            return app(JinaReaderClient::class)->read($data['url']);
        } catch (UrlFetchException $exception) {
            throw ValidationException::withMessages(['url' => $exception->getMessage()]);
        }
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'url' => $schema->string()->required()->description(
                'URL pública completa (https://...) da página a ser lida.',
            ),
        ];
    }
}
