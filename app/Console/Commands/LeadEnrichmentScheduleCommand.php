<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LeadEnrichmentRun;
use App\Services\LeadEnrichmentService;
use Illuminate\Console\Command;

/**
 * Scheduler entry point for the lead enrichment agent. Runs periodically:
 * it queues the next eligible cold lead (one per tick) and starts the
 * oldest pending run when the global slot is free. A busy slot never
 * blocks the queue — the run waits as `pending`.
 */
class LeadEnrichmentScheduleCommand extends Command
{
    protected $signature = 'lead-enrichment:schedule';

    protected $description = 'Enfileira o próximo enriquecimento de lead e inicia a run pendente mais antiga, se houver slot';

    public function handle(LeadEnrichmentService $service): int
    {
        $queued = $service->enqueueNext();
        $started = $service->dispatchNext();

        $run = $started ?? $queued;

        if (! $run instanceof LeadEnrichmentRun) {
            return self::SUCCESS;
        }

        $state = $started instanceof LeadEnrichmentRun ? 'iniciado' : 'na fila';

        $this->info("Enriquecimento {$state} para o lead {$run->opportunity_id} (tentativa {$run->attempts}).");

        return self::SUCCESS;
    }
}
