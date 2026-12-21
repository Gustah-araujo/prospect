<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Lifecycle of one lead enrichment run. `pending` waits in the queue and
 * `running` holds the single global slot; everything else is terminal.
 */
enum LeadEnrichmentRunStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Enriched = 'enriched';
    case Qualified = 'qualified';
    case Rejected = 'rejected';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function isTerminal(): bool
    {
        return $this !== self::Pending && $this !== self::Running;
    }

    /**
     * pt-BR label for logs/UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Na fila',
            self::Running => 'Em andamento',
            self::Enriched => 'Enriquecido',
            self::Qualified => 'Qualificado',
            self::Rejected => 'Reprovado',
            self::Failed => 'Falhou',
            self::Cancelled => 'Cancelada',
        };
    }
}
