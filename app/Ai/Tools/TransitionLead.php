<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Enums\LeadCycleStatus;
use App\Models\LeadEnrichmentRun;
use App\Models\Opportunity;
use App\Services\LeadCycleService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

/**
 * Applies the enrichment verdict to the lead cycle: qualifying promotes it to
 * the funnel, rejecting files it as reprovado, and enriching parks it for
 * manual review. Reuses the same transition mechanics as the leads board and
 * persists the decision reason so the owner always knows WHY the agent
 * qualified or rejected the lead.
 */
class TransitionLead implements Tool
{
    public function __construct(public LeadEnrichmentRun $run) {}

    public function description(): Stringable|string
    {
        return 'Aplica a decisão do enriquecimento no ciclo do lead: qualificado (promove ao funil), reprovado (descarta) ou enriquecido (revisão manual). Exige um motivo claro quando qualifica ou reprova. Chame após SaveEnrichment.';
    }

    public function handle(Request $request): Stringable|string
    {
        /** @var array{target: string, reason?: string|null} $data */
        $data = $request->validate([
            'target' => ['required', 'string', 'in:qualificado,reprovado,enriquecido'],
            // The owner must always know WHY the agent made the call — above
            // all when approving or rejecting.
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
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

        $reason = isset($data['reason']) ? trim((string) $data['reason']) : '';

        DB::transaction(function () use ($lead, $status, $reason): void {
            // Append at the end of the target column (same expression as the
            // manual board); qualification itself is appended by the service.
            $position = Opportunity::query()
                ->where('user_id', $lead->user_id)
                ->where('lead_status', $status->value)
                ->count();

            LeadCycleService::transition($lead, $status, $position);

            $lead->forceFill(['lead_reason' => $reason])->save();
        });

        return "Lead {$status->value}. Motivo: {$reason}";
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'target' => $schema->string()->required()->enum(['qualificado', 'reprovado', 'enriquecido'])->description(
                'Destino do lead: qualificado quando faz sentido, reprovado quando não faz, enriquecido quando a evidência é inconclusiva.',
            ),
            'reason' => $schema->string()->required()->description(
                'Motivo curto e objetivo em português da decisão. Obrigatório ao qualificar ou reprovar — o usuário precisa saber por que o lead entrou ou ficou de fora.',
            ),
        ];
    }
}
