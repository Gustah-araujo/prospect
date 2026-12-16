<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Opportunity;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued "lead demonstrou interesse no WhatsApp" e-mail to the lead owner
 * (NOTIF-02), sent when the conversation agent escalates the lead.
 *
 * The e-mail twin of LeadMarkedPotential: deliberately `ShouldQueue` —
 * e-mail is NEVER sent synchronously in the request (Phase-1 lesson, same
 * as VerifyEmail/ResetPassword). It rides on `WhatsappConversationService::escalate`
 * on top of the in-app bell, so the owner also hears about the handover away
 * from the app. No dedicated queue: the Phase-1 notifications run on the
 * default queue.
 */
class WhatsappInterestEmail extends Notification implements ShouldQueue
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
     * pt-BR mail to the owner: the contact name and the opportunity title,
     * with an action button linking the funnel board (where the Potencial
     * highlight lives).
     */
    public function toMail(object $notifiable): MailMessage
    {
        $contactName = $this->opportunity->contact?->name;

        $body = $contactName !== null
            ? sprintf(
                'O lead "%s" (%s) demonstrou interesse no WhatsApp e foi marcado como Potencial.',
                $this->opportunity->title,
                $contactName,
            )
            : sprintf('O lead "%s" demonstrou interesse no WhatsApp e foi marcado como Potencial.', $this->opportunity->title);

        return (new MailMessage)
            ->subject('Lead demonstrou interesse no WhatsApp')
            ->greeting('Olá!')
            ->line($body)
            ->action('Ver no funil', route('funnel.index'));
    }
}
