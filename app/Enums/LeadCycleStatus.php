<?php

declare(strict_types=1);

namespace App\Enums;

enum LeadCycleStatus: string
{
    case NotEnriched = 'nao_enriquecido';
    case Enriched = 'enriquecido';
    case Qualified = 'qualificado';
    case Rejected = 'reprovado';

    /**
     * Terminal statuses (Qualified/Rejected) cannot be left once reached.
     */
    public function isTerminal(): bool
    {
        return match ($this) {
            self::Qualified, self::Rejected => true,
            self::NotEnriched, self::Enriched => false,
        };
    }

    /**
     * pt-BR label for the UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::NotEnriched => 'Não enriquecido',
            self::Enriched => 'Enriquecido',
            self::Qualified => 'Qualificado',
            self::Rejected => 'Reprovado',
        };
    }
}
