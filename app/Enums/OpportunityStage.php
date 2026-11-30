<?php

declare(strict_types=1);

namespace App\Enums;

enum OpportunityStage: string
{
    case New = 'new';
    case Contacted = 'contacted';
    case Proposal = 'proposal';
    case Won = 'won';
    case Lost = 'lost';

    /**
     * Terminal stages (Won/Lost) cannot be left once reached.
     */
    public function isTerminal(): bool
    {
        return match ($this) {
            self::Won, self::Lost => true,
            self::New, self::Contacted, self::Proposal => false,
        };
    }

    /**
     * pt-BR label for the UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::New => 'Novo',
            self::Contacted => 'Contatado',
            self::Proposal => 'Proposta',
            self::Won => 'Ganho',
            self::Lost => 'Perdido',
        };
    }
}
