<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Enums\LeadCycleStatus;
use App\Models\LeadEnrichmentRun;
use App\Models\Opportunity;
use App\Services\LeadCycleService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Applies the enrichment verdict to the lead cycle: qualifying promotes it to
 * the funnel, rejecting files it as reprovado, and enriching parks it for
 * manual review. Reuses the same transition mechanics as the leads board.
 */
class TransitionLead implements Tool
{
    public function __construct(public LeadEnrichmentRun $run) {}

    public function description(): Stringable|string
    {
        return 'Aplica a decisão do enriquecimento no ciclo do lead: qualificado (promove ao funil), reprovado (descarta) ou enriquecido (revisão manual). Chame após SaveEnrichment.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{target: string, reason?: string|null} $data */
        $data = $request->validate([
            'target' => ['required', 'string', 'in:qualificado,reprovado,enriquecido'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $lead = Opportunity::query()->whereKey($this->run->opportunity_id)->first();

        if (! $lead instanceof Opportunity) {
            throw ValidationException::withMessages([
                'target' => 'O lead deste enriquecimento não foi encontrado.',
            ]);
        }

        $status = LeadCycleStatus::tryFrom($data['target']);

        if (! $status instanceof LeadCycleStatus) {
            throw ValidationException::withMessages([
                'target' => 'Destino inválido para o ciclo do lead.',
            ]);
        }

        // Append at the end of the target column (same expression as the
        // manual board); qualification itself is appended by the service.
        $position = Opportunity::query()
            ->where('user_id', $lead->user_id)
            ->where('lead_status', $status->value)
            ->count();

        LeadCycleService::transition($lead, $status, $position);

        $reason = isset($data['reason']) && trim((string) $data['reason']) !== ''
            ? ' Motivo: '.$data['reason']
            : '';

        return "Lead {$status->value}.".$reason;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'target' => $schema->string()->required()->enum(['qualificado', 'reprovado', 'enriquecido'])->description(
                'Destino do lead: qualificado quando faz sentido, reprovado quando não faz, enriquecido quando a evidência é inconclusiva.',
            ),
            'reason' => $schema->string()->nullable()->description(
                'Motivo curto em português da decisão.',
            ),
        ];
    }
}
