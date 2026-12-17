<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\OpportunityNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property OpportunityNote $resource
 */
class OpportunityNoteResource extends JsonResource
{
    /**
     * @return array{id: string, author: string, body: string, created_at: string}
     */
    public function toArray(Request $request): array
    {
        $note = $this->resource;

        return [
            'id' => (string) $note->id,
            'author' => $note->author,
            'body' => $note->body,
            'created_at' => (string) $note->created_at->toISOString(),
        ];
    }
}
