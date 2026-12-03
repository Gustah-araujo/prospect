<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $simulation_id
 * @property string $slug
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property LeadSimulation $simulation
 */
#[Fillable(['simulation_id', 'slug'])]
class LeadSimulationSkillLoad extends Model
{
    use HasUuids;

    /** @return BelongsTo<LeadSimulation, $this> */
    public function simulation(): BelongsTo
    {
        return $this->belongsTo(LeadSimulation::class, 'simulation_id');
    }
}
