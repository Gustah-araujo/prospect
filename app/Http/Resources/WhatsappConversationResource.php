<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\WhatsappConversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Conversation state shown on the funnel card: the lifecycle status (enum
 * value), the agent's decision reason and when that decision was made.
 *
 * @property WhatsappConversation $resource
 */
class WhatsappConversationResource extends JsonResource
{
    /**
     * @return array{status: string, decision_reason: string|null, decided_at: string|null}
     */
    public function toArray(Request $request): array
    {
        $conversation = $this->resource;

        return [
            'status' => $conversation->status->value,
            'decision_reason' => $conversation->decision_reason,
            // Cast guard against Carbon's `?string` toISOString signature
            // (null only for invalid dates, impossible for persisted models).
            'decided_at' => $conversation->decided_at?->toISOString(),
        ];
    }
}
