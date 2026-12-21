<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\LeadEnrichmentRunStatus;
use App\Models\LeadEnrichmentRun;
use App\Services\LeadEnrichmentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * One queued enrichment of a single cold lead. The queue retry budget lives
 * in the scheduler (up to three attempts); this job runs exactly once and
 * records the failure so the next scheduling window can decide.
 */
class EnrichLeadJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(public LeadEnrichmentRun $run) {}

    public function handle(LeadEnrichmentService $service): void
    {
        try {
            $service->run($this->run);
        } catch (Throwable $exception) {
            report($exception);

            LeadEnrichmentRun::query()->whereKey($this->run->id)->update([
                'status' => LeadEnrichmentRunStatus::Failed->value,
                'finished_at' => now(),
                'error' => mb_substr($exception->getMessage(), 0, 1000),
            ]);
        } finally {
            // The slot is free (success or failure): start the next queued
            // enrichment, so a full queue drains without waiting for the
            // scheduler tick.
            $service->dispatchNext();
        }
    }
}
