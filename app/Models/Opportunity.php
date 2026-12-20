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
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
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
 * @property string|null $lead_reason
 * @property bool $is_potential
 * @property string|null $value
 * @property int $position
 * @property Carbon|null $closed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['user_id', 'contact_id', 'title', 'stage', 'lead_status', 'lead_reason', 'is_potential', 'value', 'position', 'closed_at'])]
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
     * The most recent enrichment run for this lead, used by the details
     * dialog to show the agent's dossier and decision reason.
     *
     * @return HasOne<LeadEnrichmentRun, $this>
     */
    public function latestEnrichmentRun(): HasOne
    {
        // Subquery correlacionada em vez de `latestOfMany()`: o Eloquent agrega
        // `MAX(id)` para desempate, e o PostgreSQL não tem `max(uuid)`. A
        // subquery pelo `created_at` funciona igual em MySQL/MariaDB e PostgreSQL.
        return $this->hasOne(LeadEnrichmentRun::class)
            ->where('created_at', function ($query) {
                $query->selectRaw('max(created_at)')
                    ->from('lead_enrichment_runs as latest_enrichment_runs')
                    ->whereColumn(
                        'latest_enrichment_runs.opportunity_id',
                        'lead_enrichment_runs.opportunity_id',
                    );
            })
            ->orderByDesc('created_at');
    }

    /**
     * The contacts linked to this lead: the original one plus any gatekeeper,
     * decision maker or referral the agent added (`opportunity_contacts`).
     *
     * @return BelongsToMany<Contact, $this>
     */
    public function contacts(): BelongsToMany
    {
        return $this->belongsToMany(Contact::class, 'opportunity_contacts')
            ->withPivot(['role', 'is_primary'])
            ->withTimestamps();
    }

    /**
     * The agent's dossier for this lead: what it did, what is pending and what
     * it learned. The agent appends to it and reads it back as memory.
     *
     * @return HasMany<OpportunityNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(OpportunityNote::class)->orderBy('created_at');
    }

    /**
     * The lead's WhatsApp conversations — one per linked contact.
     *
     * @return HasMany<WhatsappConversation, $this>
     */
    public function whatsappConversations(): HasMany
    {
        return $this->hasMany(WhatsappConversation::class);
    }

    /**
     * The messages the agent scheduled for this lead (follow-ups, first
     * contact with a referral).
     *
     * @return HasMany<WhatsappScheduledMessage, $this>
     */
    public function scheduledMessages(): HasMany
    {
        return $this->hasMany(WhatsappScheduledMessage::class);
    }

    /**
     * Opportunities of the user for the sales funnel board: eager-loads the
     * contact (including soft-deleted ones, so cards keep showing the name)
     * and orders by stage and position. Pre-qualification leads stay out of
     * the funnel; common (lead_status NULL), qualified and lost opportunities
     * are returned — a lead the agent rejected is marked `lost` in the funnel
     * (and `reprovado` in the leads board), so it must show in "Perdido".
     *
     * @param  Builder<Opportunity>  $query
     * @return Builder<Opportunity>
     */
    public function scopeForBoard(Builder $query, User $user): Builder
    {
        return $query
            ->with([
                'contact' => fn (BelongsTo $contactQuery) => $contactQuery
                    ->withoutGlobalScope(SoftDeletingScope::class),
                'whatsappConversations',
                'notes',
            ])
            ->where('user_id', $user->id)
            ->where(fn (Builder $leadFilter) => $leadFilter
                ->whereNull('lead_status')
                ->orWhere('lead_status', LeadCycleStatus::Qualified->value)
                ->orWhere('stage', OpportunityStage::Lost->value))
            ->orderBy('stage')
            ->orderBy('position');
    }

    /**
     * Leads of the user for the leads board: every cycle status
     * (nao_enriquecido/enriquecido/qualificado/reprovado), eager-loading the
     * contact (including soft-deleted ones, so cards keep showing the name)
     * and ordering by lead status and position.
     *
     * Qualified cards also live in the funnel after promotion, so they appear
     * on BOTH boards: here as a read-only record of the decision, there as the
     * working card. Drag out of the leads board is blocked for terminal
     * statuses (including qualificado).
     *
     * @param  Builder<Opportunity>  $query
     * @return Builder<Opportunity>
     */
    public function scopeForLeadsBoard(Builder $query, User $user): Builder
    {
        return $query
            ->with([
                'contact' => fn (BelongsTo $contactQuery) => $contactQuery
                    ->withoutGlobalScope(SoftDeletingScope::class),
                'whatsappConversations',
                'notes',
            ])
            ->where('user_id', $user->id)
            ->whereIn('lead_status', array_map(
                static fn (LeadCycleStatus $status): string => $status->value,
                LeadCycleStatus::cases(),
            ))
            ->orderBy('lead_status')
            ->orderBy('position');
    }
}
