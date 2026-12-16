<?php

declare(strict_types=1);

namespace App\Ai\Tools\Concerns;

use App\Models\LeadEnrichmentRun;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Enforces the per-lead Apify lookup budget. The counter lives in the cache
 * (keyed by run) so it survives across tool calls without a schema change.
 */
trait ConsumesApifyQuota
{
    /**
     * @throws ValidationException
     */
    private function claimApifyQuery(LeadEnrichmentRun $run): void
    {
        $key = "apify:queries:{$run->id}";
        $limit = $this->apifyQueryLimit();

        Cache::add($key, 0, now()->addHours(6));

        $used = Cache::get($key, 0);
        $used = is_numeric($used) ? (int) $used : 0;

        if ($used >= $limit) {
            throw ValidationException::withMessages([
                'query' => "Limite de {$limit} consultas Apify por lead atingido.",
            ]);
        }

        Cache::increment($key);
    }

    private function apifyQueryLimit(): int
    {
        $value = config('lead_enrichment.max_apify_queries_per_lead', 2);

        return is_numeric($value) && (int) $value > 0 ? (int) $value : 2;
    }
}
