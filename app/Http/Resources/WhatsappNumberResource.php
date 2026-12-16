<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\WhatsappNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property WhatsappNumber $resource
 */
class WhatsappNumberResource extends JsonResource
{
    /**
     * @return array{id: string, label: string, instance_name: string, integration: string, integration_label: string, status: string, status_label: string, badge_variant: string, remote_number: string|null, connected_at: string|null}
     */
    public function toArray(Request $request): array
    {
        $number = $this->resource;

        return [
            'id' => (string) $number->id,
            'label' => $number->label,
            'instance_name' => $number->instance_name,
            'integration' => $number->integration->value,
            'integration_label' => $number->integration->label(),
            'status' => $number->status->value,
            'status_label' => $number->status->label(),
            'badge_variant' => $number->status->badgeVariant(),
            'remote_number' => $number->remote_number,
            'connected_at' => $number->connected_at?->toISOString(),
        ];
    }
}
