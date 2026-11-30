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
     * @return array{id: string, name: string, email: string|null, phone: string|null, company: string|null, notes: string|null, created_at: string, updated_at: string}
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
            // Cast guards against Carbon's `?string` toISOString signature
            // (null only for invalid dates, impossible for persisted models).
            'created_at' => (string) $contact->created_at->toISOString(),
            'updated_at' => (string) $contact->updated_at->toISOString(),
        ];
    }
}
