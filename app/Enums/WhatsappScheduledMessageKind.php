<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Why a message was scheduled: a follow-up with the same contact, or the
 * first contact with another person (a referral the lead pointed to).
 */
enum WhatsappScheduledMessageKind: string
{
    case FollowUp = 'follow_up';
    case NewContact = 'new_contact';

    public function label(): string
    {
        return match ($this) {
            self::FollowUp => 'Follow-up',
            self::NewContact => 'Novo contato',
        };
    }
}
