<?php

declare(strict_types=1);

namespace App\Enums;

enum ProspectRunStatus: string
{
    case Running = 'running';
    case AwaitingScrape = 'awaiting_scrape';
    case Completed = 'completed';
    case Failed = 'failed';

    public function isTerminal(): bool
    {
        return match ($this) {
            self::Completed, self::Failed => true,
            self::Running, self::AwaitingScrape => false,
        };
    }

    /**
     * pt-BR label for the Agents screen.
     */
    public function label(): string
    {
        return match ($this) {
            self::Running => 'Em andamento',
            self::AwaitingScrape => 'Aguardando scraper',
            self::Completed => 'Concluída',
            self::Failed => 'Falhou',
        };
    }
}
