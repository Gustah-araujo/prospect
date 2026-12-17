<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Lifecycle of a message the agent scheduled for later (a follow-up or the
 * first contact with another person a referral pointed to).
 */
enum WhatsappScheduledMessageStatus: string
{
    case Scheduled = 'scheduled';
    case Sent = 'sent';
    case Cancelled = 'cancelled';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Scheduled => 'Agendada',
            self::Sent => 'Enviada',
            self::Cancelled => 'Cancelada',
            self::Failed => 'Falhou',
        };
    }
}
