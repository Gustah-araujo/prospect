<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Lifecycle of one WhatsApp conversation with a lead. `queued` and `active`
 * are the in-progress states (the agent may still act); the other three are
 * terminal and never trigger new turns — the human took over.
 */
enum WhatsappConversationStatus: string
{
    case Queued = 'queued';
    case Active = 'active';
    case Escalated = 'escalated';
    case Rejected = 'rejected';
    case Failed = 'failed';

    /**
     * In-progress conversations: still waiting for the contact job (queued)
     * or with the agent talking to the lead (active).
     */
    public function isActive(): bool
    {
        return match ($this) {
            self::Queued, self::Active => true,
            self::Escalated, self::Rejected, self::Failed => false,
        };
    }

    /**
     * Terminal statuses cannot be left once reached.
     */
    public function isTerminal(): bool
    {
        return match ($this) {
            self::Queued, self::Active => false,
            self::Escalated, self::Rejected, self::Failed => true,
        };
    }

    /**
     * pt-BR label for the UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Enfileirada',
            self::Active => 'Em conversa',
            self::Escalated => 'Escalada',
            self::Rejected => 'Reprovada',
            self::Failed => 'Falhou',
        };
    }
}
