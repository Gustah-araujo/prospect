<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Contact;
use App\Models\User;

/**
 * Pure business rules for contacts — no HTTP or controller concerns.
 */
class ContactService
{
    /**
     * @param  array<string, mixed>  $data  Validated contact attributes (may carry the `send_to_agents` flag)
     */
    public static function create(User $user, array $data): Contact
    {
        $sendToAgents = self::pullSendToAgents($data);

        $contact = $user->contacts()->create($data);

        if ($sendToAgents) {
            LeadCycleService::createLeadFromContact($user, $contact);
        }

        return $contact;
    }

    /**
     * @param  array<string, mixed>  $data  Validated contact attributes (may carry the `send_to_agents` flag)
     */
    public static function update(Contact $contact, array $data): Contact
    {
        $sendToAgents = self::pullSendToAgents($data);

        $contact->update($data);

        // Checking the flag converts the contact into a lead (no-op when an
        // active lead already exists); unchecking it NEVER destroys one —
        // deactivating leads is an explicit agents-cycle action (LEAD-01).
        if ($sendToAgents) {
            LeadCycleService::createLeadFromContact($contact->user, $contact);
        }

        return $contact->refresh();
    }

    /**
     * Soft delete: opportunities keep the contact name via `withTrashed` (TD7).
     */
    public static function delete(Contact $contact): void
    {
        $contact->delete();
    }

    /**
     * Remove the non-persistent `send_to_agents` flag from the payload and
     * report whether the contact should be handed to the agents (LEAD-01).
     *
     * @param  array<string, mixed>  $data
     */
    private static function pullSendToAgents(array &$data): bool
    {
        $sendToAgents = (bool) ($data['send_to_agents'] ?? false);

        unset($data['send_to_agents']);

        return $sendToAgents;
    }
}
