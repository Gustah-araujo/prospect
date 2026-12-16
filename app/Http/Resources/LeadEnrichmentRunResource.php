<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\LeadEnrichmentRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The enrichment dossier shown in the lead details dialog: agent verdict,
 * fit score, pains/signals and the sources used for the decision.
 *
 * @property LeadEnrichmentRun $resource
 */
class LeadEnrichmentRunResource extends JsonResource
{
    /**
     * @return array{id: string, status: string, verdict: string|null, fit_score: int|null, company_size: string|null, summary: string|null, pains: list<string>, signals: list<string>, sources: list<string>, attempts: int, error: string|null, started_at: string|null, finished_at: string|null}
     */
    public function toArray(Request $request): array
    {
        $run = $this->resource;
        $findings = $run->findings ?? [];

        // Prefer the eager-loaded relation (Agents screen) and fall back to a
        // lazy load for the nested OpportunityResource context.
        $opportunity = $run->relationLoaded('opportunity')
            ? $run->opportunity
            : $run->opportunity()->first();

        return [
            'id' => (string) $run->id,
            'status' => $run->status->value,
            'status_label' => $run->status->label(),
            'lead_title' => $opportunity?->title,
            'contact_name' => $run->contact?->name,
            'verdict' => is_string($findings['verdict'] ?? null) ? $findings['verdict'] : null,
            'fit_score' => is_numeric($findings['fit_score'] ?? null) ? (int) $findings['fit_score'] : null,
            'company_size' => is_string($findings['company_size'] ?? null) ? $findings['company_size'] : null,
            'summary' => is_string($findings['summary'] ?? null) ? $findings['summary'] : null,
            'pains' => $this->stringList($findings['pains'] ?? []),
            'signals' => $this->stringList($findings['signals'] ?? []),
            'sources' => $this->stringList($findings['sources'] ?? []),
            'attempts' => (int) $run->attempts,
            'error' => $run->error,
            'started_at' => $run->started_at?->toISOString(),
            'finished_at' => $run->finished_at?->toISOString(),
        ];
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $values): array
    {
        if (! is_array($values)) {
            return [];
        }

        $items = [];

        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                $items[] = $value;
            }
        }

        return $items;
    }
}
