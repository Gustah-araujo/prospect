<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\LeadEnrichmentRun;
use App\Models\LeadSimulation;
use App\Models\ProspectRun;
use App\Models\WhatsappConversation;
use Illuminate\Contracts\Queue\Job;

/**
 * Extracts the stable identifiers a queued job carries in its serialized
 * payload, so every log line of a turn can be correlated without changing the
 * job classes. `SerializesModels` writes `{displayName, uuid}` for each model
 * the job holds, which is enough to identify the run and its owner.
 */
final class JobContext
{
    /**
     * @return array{job: string, job_id: string|null, queue: string|null, run_type: string|null, run_id: string|null}
     */
    public static function fromJob(Job $job): array
    {
        $payload = json_decode($job->getRawBody(), true);

        $runType = null;
        $runId = null;

        if (is_array($payload)) {
            foreach ((array) ($payload['data'] ?? []) as $item) {
                if (! is_array($item) || ! isset($item['displayName'], $item['uuid'])) {
                    continue;
                }

                $runType = self::runTypeFor((string) $item['displayName']);

                if ($runType !== null) {
                    $runId = (string) $item['uuid'];

                    break;
                }
            }
        }

        return [
            'job' => $job->resolveName(),
            'job_id' => $job->getJobId(),
            'queue' => $job->getQueue(),
            'run_type' => $runType,
            'run_id' => $runId,
        ];
    }

    private static function runTypeFor(string $model): ?string
    {
        return match (true) {
            is_a($model, ProspectRun::class, true) => 'prospect_run',
            is_a($model, LeadEnrichmentRun::class, true) => 'lead_enrichment_run',
            is_a($model, WhatsappConversation::class, true) => 'whatsapp_conversation',
            is_a($model, LeadSimulation::class, true) => 'lead_simulation',
            default => null,
        };
    }
}
