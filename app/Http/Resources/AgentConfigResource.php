<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\AgentConfig;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property AgentConfig $resource
 */
class AgentConfigResource extends JsonResource
{
    /**
     * Delivered as the `config` prop of the Settings/Agent page. A pending
     * user receives an empty (unpersisted) model: null identity fields, no
     * style examples and no completion timestamp.
     *
     * Each style example carries a stable uuid `id` (legacy rows recorded
     * before the id existed are normalized on their next write — see
     * AgentConfigService::recordStyleExample).
     *
     * @return array{service_description: string|null, niches: string|null, tone_summary: string|null, style_examples: array<int, array{id: string, scenario: string, response: string}>, config_completed_at: string|null}
     */
    public function toArray(Request $request): array
    {
        $config = $this->resource;

        return [
            'service_description' => $config->service_description,
            'niches' => $config->niches,
            'tone_summary' => $config->tone_summary,
            // The cast returns null for an unpersisted model — the UI list
            // expects an array in every state.
            'style_examples' => $config->style_examples ?? [],
            'config_completed_at' => $config->config_completed_at?->toISOString(),
        ];
    }
}
