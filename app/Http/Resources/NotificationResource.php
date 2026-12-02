<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * In-app notification payload (LEAD-04): the `data` array is stored JSON
 * (title/body + potential-specific keys), delivered as-is — the page only
 * renders known keys.
 *
 * @property DatabaseNotification $resource
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array{id: string, data: array<string, mixed>, read_at: string|null, created_at: string}
     */
    public function toArray(Request $request): array
    {
        $notification = $this->resource;

        return [
            'id' => (string) $notification->id,
            'data' => $notification->data,
            'read_at' => $notification->read_at?->toISOString(),
            // Cast guards against Carbon's `?string` toISOString signature
            // (null only for invalid dates, impossible for persisted rows).
            'created_at' => (string) $notification->created_at?->toISOString(),
        ];
    }
}
