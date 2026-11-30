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
     * @param  array<string, mixed>  $data  Validated contact attributes
     */
    public static function create(User $user, array $data): Contact
    {
        return $user->contacts()->create($data);
    }

    /**
     * @param  array<string, mixed>  $data  Validated contact attributes
     */
    public static function update(Contact $contact, array $data): Contact
    {
        $contact->update($data);

        return $contact->refresh();
    }

    /**
     * Soft delete: opportunities keep the contact name via `withTrashed` (TD7).
     */
    public static function delete(Contact $contact): void
    {
        $contact->delete();
    }
}
