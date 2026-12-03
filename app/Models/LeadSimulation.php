<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $user_id
 * @property string|null $nicho
 * @property array{nome: string, empresa: string, area: string, publico: array{site: string, digital: string, resumo: string}, privado: array{dores: list<string>, necessidades: list<string>, etapa: string, tom: string}}|null $persona
 * @property string|null $conversation_id
 * @property Carbon|null $pending_since
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property User $user
 * @property Collection<int, LeadSimulationSkillLoad> $skillLoads
 */
#[Fillable(['user_id', 'nicho', 'persona', 'conversation_id', 'pending_since'])]
class LeadSimulation extends Model
{
    use HasUuids;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<LeadSimulationSignal, $this> */
    public function signals(): HasMany
    {
        return $this->hasMany(LeadSimulationSignal::class, 'simulation_id');
    }

    /** @return HasMany<LeadSimulationSkillLoad, $this> */
    public function skillLoads(): HasMany
    {
        return $this->hasMany(LeadSimulationSkillLoad::class, 'simulation_id');
    }

    protected function casts(): array
    {
        return [
            'persona' => 'array',
            'pending_since' => 'datetime',
        ];
    }
}
