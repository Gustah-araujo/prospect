<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\LeadSimulation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property LeadSimulation $resource
 */
class LeadSimulationResource extends JsonResource
{
    /**
     * @return array{id: string, persona: array{nome: string, empresa: string, area: string, publico: array{site: string, digital: string, resumo: string}, privado: array{dores: list<string>, necessidades: list<string>, etapa: string, tom: string}}|null}
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'persona' => $this->resource->persona,
        ];
    }
}
