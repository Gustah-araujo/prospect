<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use Database\Factories\OpportunityFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $user_id
 * @property string $contact_id
 * @property string $title
 * @property OpportunityStage $stage
 * @property LeadCycleStatus|null $lead_status
 * @property bool $is_potential
 * @property string|null $value
 * @property int $position
 * @property Carbon|null $closed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['user_id', 'contact_id', 'title', 'stage', 'lead_status', 'is_potential', 'value', 'position', 'closed_at'])]
class Opportunity extends Model
{
    /** @use HasFactory<OpportunityFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected function casts(): array
    {
        return [
            'stage' => OpportunityStage::class,
            'lead_status' => LeadCycleStatus::class,
            'is_potential' => 'boolean',
            'value' => 'decimal:2',
            'position' => 'integer',
            'closed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /** @return HasMany<LeadEnrichmentRun, $this> */
    public function enrichmentRuns(): HasMany
    {
        return $this->hasMany(LeadEnrichmentRun::class);
    }

    /**
     * Opportunities of the user for the sales funnel board: eager-loads the
     * contact (including soft-deleted ones, so cards keep showing the name)
     * and orders by stage and position. Pre-qualification leads stay out of
     * the funnel; only common (lead_status NULL) and qualified opportunities
     * are returned.
     *
     * @param  Builder<Opportunity>  $query
     * @return Builder<Opportunity>
     */
    public function scopeForBoard(Builder $query, User $user): Builder
    {
        return $query
            ->with(['contact' => fn (BelongsTo $contactQuery) => $contactQuery
                ->withoutGlobalScope(SoftDeletingScope::class)])
            ->where('user_id', $user->id)
            ->where(fn (Builder $leadFilter) => $leadFilter
                ->whereNull('lead_status')
                ->orWhere('lead_status', LeadCycleStatus::Qualified->value))
            ->orderBy('stage')
            ->orderBy('position');
    }

    /**
     * Leads of the user for the leads board: pre-qualification statuses only
     * (nao_enriquecido/enriquecido/reprovado), eager-loading the contact
     * (including soft-deleted ones, so cards keep showing the name) and
     * ordering by lead status and position.
     *
     * @param  Builder<Opportunity>  $query
     * @return Builder<Opportunity>
     */
    public function scopeForLeadsBoard(Builder $query, User $user): Builder
    {
        return $query
            ->with(['contact' => fn (BelongsTo $contactQuery) => $contactQuery
                ->withoutGlobalScope(SoftDeletingScope::class)])
            ->where('user_id', $user->id)
            ->whereIn('lead_status', [
                LeadCycleStatus::NotEnriched->value,
                LeadCycleStatus::Enriched->value,
                LeadCycleStatus::Rejected->value,
            ])
            ->orderBy('lead_status')
            ->orderBy('position');
    }
}
