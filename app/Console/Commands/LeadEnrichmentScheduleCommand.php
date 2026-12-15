<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LeadEnrichmentRun;
use App\Services\LeadEnrichmentService;
use Illuminate\Console\Command;

/**
 * Scheduler entry point for the lead enrichment agent. Runs periodically:
 * when no enrichment is active and an eligible cold lead exists, it claims the
 * lead and dispatches the queued enrichment turn.
 */
class LeadEnrichmentScheduleCommand extends Command
{
    protected $signature = 'lead-enrichment:schedule';

    protected $description = 'Agenda o próximo enriquecimento de lead (um por vez), se houver lead frio elegível';

    public function handle(LeadEnrichmentService $service): int
    {
        $run = $service->scheduleNext();

        if (! $run instanceof LeadEnrichmentRun) {
            return self::SUCCESS;
        }

        $this->info("Enriquecimento agendado para o lead {$run->opportunity_id} (tentativa {$run->attempts}).");

        return self::SUCCESS;
    }
}
