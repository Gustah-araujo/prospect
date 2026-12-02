<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LeadSignal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $user_id
 * @property string|null $simulation_id
 * @property LeadSignal $signal
 * @property string|null $excerpt
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'simulation_id', 'signal', 'excerpt'])]
class LeadSimulationSignal extends Model
{
    use HasUuids;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<LeadSimulation, $this> */
    public function simulation(): BelongsTo
    {
        return $this->belongsTo(LeadSimulation::class, 'simulation_id');
    }

    protected function casts(): array
    {
        return [
            'signal' => LeadSignal::class,
        ];
    }
}
