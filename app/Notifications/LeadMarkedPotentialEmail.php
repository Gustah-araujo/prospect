<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Opportunity;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued "lead marcado como Potencial" e-mail to the lead owner (NOTIF-01).
 *
 * The e-mail twin of LeadMarkedPotential: deliberately `ShouldQueue` —
 * e-mail is NEVER sent synchronously in the request (Phase-1 lesson, same
 * as VerifyEmail/ResetPassword), so markPotential stays fast and the array
 * queue driver only delivers it in dev/production workers. No dedicated
 * queue: the Phase-1 notifications run on the default queue.
 */
class LeadMarkedPotentialEmail extends Notification implements ShouldQueue
{
    public function __construct(
        private readonly Opportunity $opportunity,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * pt-BR mail to the owner: the lead (title) and the contact name
     * whenever the lead still has one, with an action button linking the
     * funnel board (where the Potencial highlight lives).
     */
    public function toMail(object $notifiable): MailMessage
    {
        $contactName = $this->opportunity->contact?->name;

        $body = $contactName !== null
            ? sprintf('O lead "%s" (%s) foi marcado como Potencial.', $this->opportunity->title, $contactName)
            : sprintf('O lead "%s" foi marcado como Potencial.', $this->opportunity->title);

        return (new MailMessage)
            ->subject('Lead marcado como Potencial')
            ->greeting('Olá!')
            ->line($body)
            ->action('Ver no funil', route('funnel.index'));
    }
}
