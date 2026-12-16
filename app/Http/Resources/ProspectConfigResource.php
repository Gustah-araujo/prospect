<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ProspectConfig;
use App\Services\ProspectConfigService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The `config` prop of the Agents/Index page. An unpersisted model (config
 * never saved) renders blank city/keywords with the scraper defaults, so the
 * form always has a complete payload.
 *
 * @property ProspectConfig $resource
 */
class ProspectConfigResource extends JsonResource
{
    /**
     * @return array{city: string, keywords: list<string>, params: array<string, mixed>}
     */
    public function toArray(Request $request): array
    {
        $config = $this->resource;
        $params = app(ProspectConfigService::class)->params($config);

        return [
            'city' => $config->city ?? '',
            'keywords' => $config->keywords ?? [],
            'params' => $params,
        ];
    }
}
