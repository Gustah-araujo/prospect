<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\ProspectRun;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One prospecting run listed on the Agents screen: what was searched, the
 * scraper job, the import counters and the failure reason.
 *
 * @property ProspectRun $resource
 */
class ProspectRunResource extends JsonResource
{
    /**
     * @return array{id: string, city: string, keywords: list<string>, params: array<string, mixed>|null, status: string, status_label: string, scraper_job_id: string|null, imported_count: int, skipped_count: int, error: string|null, next_check_at: string|null, created_at: string|null}
     */
    public function toArray(Request $request): array
    {
        $run = $this->resource;

        return [
            'id' => (string) $run->id,
            'city' => $run->city,
            'keywords' => $run->keywords ?? [],
            'params' => $run->params ?? [],
            'status' => $run->status->value,
            'status_label' => $run->status->label(),
            'scraper_job_id' => $run->scraper_job_id,
            'imported_count' => (int) $run->imported_count,
            'skipped_count' => (int) $run->skipped_count,
            'error' => $run->error,
            'next_check_at' => $run->next_check_at?->toISOString(),
            'created_at' => $run->created_at?->toISOString(),
        ];
    }
}
