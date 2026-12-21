<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LeadEnrichmentRunStatus;
use Database\Factories\LeadEnrichmentRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $user_id
 * @property string $opportunity_id
 * @property string|null $contact_id
 * @property LeadEnrichmentRunStatus $status
 * @property int $attempts
 * @property array<string, mixed>|null $findings
 * @property string|null $conversation_id
 * @property string|null $error
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property User $user
 * @property Opportunity $opportunity
 * @property Contact|null $contact
 */
#[Fillable([
    'user_id',
    'opportunity_id',
    'contact_id',
    'status',
    'attempts',
    'findings',
    'conversation_id',
    'error',
    'started_at',
    'finished_at',
])]
class LeadEnrichmentRun extends Model
{
    /** @use HasFactory<LeadEnrichmentRunFactory> */
    use HasFactory, HasUuids;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Opportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * Runs that currently hold the global enrichment slot.
     *
     * @param  Builder<LeadEnrichmentRun>  $query
     * @return Builder<LeadEnrichmentRun>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', LeadEnrichmentRunStatus::Running->value);
    }

    /**
     * Runs waiting for the global slot, oldest first.
     *
     * @param  Builder<LeadEnrichmentRun>  $query
     * @return Builder<LeadEnrichmentRun>
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', LeadEnrichmentRunStatus::Pending->value);
    }

    protected function casts(): array
    {
        return [
            'status' => LeadEnrichmentRunStatus::class,
            'attempts' => 'integer',
            'findings' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
