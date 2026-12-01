<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Contact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property Contact $resource
 */
class ContactResource extends JsonResource
{
    /**
     * @return array{id: string, name: string, email: string|null, phone: string|null, company: string|null, notes: string|null, has_active_lead: bool, created_at: string, updated_at: string}
     */
    public function toArray(Request $request): array
    {
        $contact = $this->resource;

        return [
            'id' => (string) $contact->id,
            'name' => $contact->name,
            'email' => $contact->email,
            'phone' => $contact->phone,
            'company' => $contact->company,
            'notes' => $contact->notes,
            // Whether the contact is already queued as an active lead —
            // drives the "Enviar para os agentes" checkbox state (LEAD-01).
            'has_active_lead' => $contact->hasActiveLead(),
            // Cast guards against Carbon's `?string` toISOString signature
            // (null only for invalid dates, impossible for persisted models).
            'created_at' => (string) $contact->created_at->toISOString(),
            'updated_at' => (string) $contact->updated_at->toISOString(),
        ];
    }
}
