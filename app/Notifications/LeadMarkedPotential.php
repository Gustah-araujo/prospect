<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Opportunity;
use Illuminate\Notifications\Notification;

/**
 * In-app "lead marcado como Potencial" notification (LEAD-04).
 *
 * Deliberately sync on the database channel — no ShouldQueue: the row is
 * written inside the markPotential transaction so the header bell lights
 * up instantly (no worker dependency in dev/E2E). The queued e-mail twin
 * arrives in a later task (NOTIF-01).
 */
class LeadMarkedPotential extends Notification
{
    public function __construct(
        private readonly Opportunity $opportunity,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Database payload (pt-BR): the lead (id + title) and the contact
     * name whenever the lead still has one.
     *
     * @return array{title: string, body: string, opportunity_id: string, contact_name: string|null}
     */
    public function toArray(object $notifiable): array
    {
        $contactName = $this->opportunity->contact?->name;

        return [
            'title' => 'Lead marcado como Potencial',
            'body' => $contactName !== null
                ? sprintf('O lead "%s" (%s) foi marcado como Potencial.', $this->opportunity->title, $contactName)
                : sprintf('O lead "%s" foi marcado como Potencial.', $this->opportunity->title),
            'opportunity_id' => (string) $this->opportunity->id,
            'contact_name' => $contactName,
        ];
    }
}
