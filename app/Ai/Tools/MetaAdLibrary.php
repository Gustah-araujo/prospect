<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Ai\Tools\Concerns\ConsumesApifyQuota;
use App\Ai\Tools\Concerns\FormatsLookupResults;
use App\Models\LeadEnrichmentRun;
use App\Services\ApifyClient;
use App\Services\ApifyException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Reads a page's ads from the Meta Ad Library through Apify and returns a
 * compact advertiser summary — a marketing-maturity and size signal for the
 * enrichment agent's fit judgement.
 */
class MetaAdLibrary implements Tool
{
    use ConsumesApifyQuota, FormatsLookupResults;

    private const ACTOR = 'apify/facebook-ads-scraper';

    private const MAX_ADS = 5;

    public function __construct(public LeadEnrichmentRun $run) {}

    public function description(): Stringable|string
    {
        return 'Consulta os anúncios de uma página no Meta Ad Library (Apify) e devolve página, curtidas, categoria, status e os anúncios recentes. Use para inferir maturidade de marketing e porte do lead.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{url: string, resultsLimit?: int|null} $data */
        $data = $request->validate([
            'url' => ['required', 'string', 'max:2000'],
            'resultsLimit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $this->claimApifyQuery($this->run);

        $limit = $data['resultsLimit'] ?? self::MAX_ADS;

        try {
            $items = app(ApifyClient::class)->run(self::ACTOR, [
                'startUrls' => [['url' => $this->normalizeUrl($data['url'])]],
                'resultsLimit' => $limit,
                'activeStatus' => 'active',
            ], $limit);
        } catch (ApifyException $exception) {
            throw ValidationException::withMessages(['url' => $exception->getMessage()]);
        }

        return $this->format($items, $limit);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'url' => $schema->string()->required()->description(
                'URL da página do Facebook, URL da Meta Ad Library ou nome da página (ex.: clinicasorriso).',
            ),
            'resultsLimit' => $schema->integer()->nullable()->min(1)->max(20)->description(
                'Quantidade máxima de anúncios (padrão: 5).',
            ),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function format(array $items, int $limit): string
    {
        if ($items === []) {
            return 'Nenhum anúncio encontrado no Meta Ad Library.';
        }

        $lines = [];

        foreach (array_slice($items, 0, $limit) as $item) {
            $lines[] = $this->formatAd($item);
        }

        return implode("\n", array_filter($lines));
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function formatAd(array $item): string
    {
        $snapshot = $item['snapshot'] ?? null;
        $snapshot = is_array($snapshot) ? $snapshot : [];

        $header = '- '.$this->text($item, 'pageName', 'página não informada');
        $header .= ($item['isActive'] ?? null) === true ? ' [ativo]' : ' [inativo]';

        $start = $this->text($item, 'startDateFormatted');
        $end = $this->text($item, 'endDateFormatted');

        if ($start !== '') {
            $header .= " · início {$start}";
        }

        if ($end !== '') {
            $header .= " · fim {$end}";
        }

        $header .= ' · plataformas: '.$this->platforms($item['publisherPlatform'] ?? null);

        $likes = $this->number($snapshot, 'pageLikeCount');

        if ($likes !== 'não informado') {
            $header .= " · curtidas: {$likes}";
        }

        $categories = $this->categories($snapshot['pageCategories'] ?? null);

        if ($categories !== '') {
            $header .= " · categoria: {$categories}";
        }

        $body = $this->adBody($snapshot);

        return $body !== '' ? $header."\n  ".$body : $header;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function adBody(array $snapshot): string
    {
        $body = $snapshot['body'] ?? null;
        $text = '';

        if (is_array($body)) {
            $text = $this->text($this->withStringKeys($body), 'text');
        } elseif (is_string($body)) {
            $text = $body;
        }

        /** @var list<string> $parts */
        $parts = array_filter([
            $text !== '' ? mb_substr($text, 0, 300) : '',
            $this->text($snapshot, 'caption'),
            $this->text($snapshot, 'linkUrl'),
        ]);

        return implode(' | ', $parts);
    }

    private function platforms(mixed $value): string
    {
        return $this->labels($value, 4);
    }

    private function categories(mixed $value): string
    {
        return $this->labels($value, 3);
    }

    private function labels(mixed $value, int $limit): string
    {
        if (! is_array($value) || $value === []) {
            return 'não informada';
        }

        $labels = [];

        foreach ($value as $item) {
            if (is_string($item) && trim($item) !== '') {
                $labels[] = trim($item);
            }
        }

        $labels = array_values(array_unique($labels));

        return $labels === [] ? 'não informada' : implode(', ', array_slice($labels, 0, $limit));
    }

    private function normalizeUrl(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if (str_starts_with($value, 'http://') || str_starts_with($value, 'https://')) {
            return $value;
        }

        return 'https://www.facebook.com/'.ltrim($value, '/@');
    }
}
