<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Lifecycle of one lead enrichment run. Only `running` is active: everything
 * else is terminal and frees the global slot for the next cold lead.
 */
enum LeadEnrichmentRunStatus: string
{
    case Running = 'running';
    case Enriched = 'enriched';
    case Qualified = 'qualified';
    case Rejected = 'rejected';
    case Failed = 'failed';

    public function isTerminal(): bool
    {
        return $this !== self::Running;
    }

    /**
     * pt-BR label for logs/UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::Running => 'Em andamento',
            self::Enriched => 'Enriquecido',
            self::Qualified => 'Qualificado',
            self::Rejected => 'Reprovado',
            self::Failed => 'Falhou',
        };
    }
}
