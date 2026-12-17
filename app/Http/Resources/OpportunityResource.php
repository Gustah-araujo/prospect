<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\WhatsappConversationStatus;
use App\Models\Opportunity;
use App\Models\WhatsappConversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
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
     * @return array{id: string, title: string, stage: string, lead_status: string|null, lead_reason: string|null, is_potential: bool, value: float|null, position: int, closed_at: string|null, created_at: string, contact: ContactResource, latest_enrichment_run: LeadEnrichmentRunResource|null, whatsapp_conversation: WhatsappConversationResource|null, whatsapp_conversations_count: int|null, notes: AnonymousResourceCollection}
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
            // Why the lead was qualified/rejected — written by the agent and
            // shown in the details dialog. Null until a decision is made.
            'lead_reason' => $opportunity->lead_reason,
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
            // Nested-model rule: the dossier is wrapped in its own Resource
            // and only present when the board query eager-loaded it.
            'latest_enrichment_run' => new LeadEnrichmentRunResource(
                $this->whenLoaded('latestEnrichmentRun')
            ),
            // Nested-model rule: the WhatsApp conversation is wrapped in its
            // own Resource and only present when the board query eager-loaded
            // the conversations (null when the lead was never contacted).
            'whatsapp_conversation' => $this->primaryConversation(),
            'whatsapp_conversations_count' => $opportunity->relationLoaded('whatsappConversations')
                ? $opportunity->whatsappConversations->count()
                : null,
            // The agent's dossier thread (what it did, what is pending).
            'notes' => OpportunityNoteResource::collection($this->whenLoaded('notes')),
        ];
    }

    /**
     * The conversation the card should surface: an escalated one when any
     * exists (the human must act), otherwise the primary contact's, otherwise
     * the first. Null when the lead was never contacted.
     */
    private function primaryConversation(): ?WhatsappConversationResource
    {
        if (! $this->resource->relationLoaded('whatsappConversations')) {
            return null;
        }

        $conversations = $this->resource->whatsappConversations;

        $conversation = $conversations->firstWhere('status', WhatsappConversationStatus::Escalated)
            ?? $conversations->firstWhere('contact_id', $this->resource->contact_id)
            ?? $conversations->first();

        return $conversation instanceof WhatsappConversation
            ? new WhatsappConversationResource($conversation)
            : null;
    }
}
