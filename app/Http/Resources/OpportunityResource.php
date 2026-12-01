<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Opportunity;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Board card payload. The list is FLAT (ordered by stage + position); the
 * Funnel/Index page groups it by stage client-side.
 *
 * @property Opportunity $resource
 */
class OpportunityResource extends JsonResource
{
    /**
     * @return array{id: string, title: string, stage: string, lead_status: string|null, is_potential: bool, value: float|null, position: int, closed_at: string|null, created_at: string, contact: ContactResource}
     */
    public function toArray(Request $request): array
    {
        $opportunity = $this->resource;

        return [
            'id' => (string) $opportunity->id,
            'title' => $opportunity->title,
            'stage' => $opportunity->stage->value,
            // Lead-cycle fields (LEAD-02): present on every card; null /
            // false for plain funnel opportunities.
            'lead_status' => $opportunity->lead_status?->value,
            'is_potential' => (bool) $opportunity->is_potential,
            'value' => $opportunity->value !== null ? (float) $opportunity->value : null,
            'position' => $opportunity->position,
            'closed_at' => $opportunity->closed_at?->toISOString(),
            // Cast guards against Carbon's `?string` toISOString signature
            // (null only for invalid dates, impossible for persisted models).
            'created_at' => (string) $opportunity->created_at?->toISOString(),
            // Nested-model rule: the contact is always wrapped in its own
            // Resource (soft-deleted contacts are eager-loaded by forBoard,
            // so cards keep showing the name).
            'contact' => new ContactResource($this->whenLoaded('contact')),
        ];
    }
}
