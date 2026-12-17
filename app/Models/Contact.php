<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LeadCycleStatus;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $user_id
 * @property User $user
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $company
 * @property string|null $notes
 * @property string|null $source
 * @property string|null $external_id
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['user_id', 'name', 'email', 'phone', 'company', 'notes', 'source', 'external_id', 'metadata'])]
class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory, HasUuids, SoftDeletes;

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Opportunity, $this> */
    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    /**
     * Opportunities this contact is linked to through the pivot (as the
     * original contact, a gatekeeper, a decision maker or a referral).
     *
     * @return BelongsToMany<Opportunity, $this>
     */
    public function linkedOpportunities(): BelongsToMany
    {
        return $this->belongsToMany(Opportunity::class, 'opportunity_contacts')
            ->withPivot(['role', 'is_primary'])
            ->withTimestamps();
    }

    /**
     * Whether the contact already has a lead in an ACTIVE pre-qualification
     * status (nao_enriquecido/enriquecido). Terminal statuses (qualificado/
     * reprovado) do not count — the contact is free to receive a new lead
     * after the old one leaves the queue (LEAD-01).
     */
    public function hasActiveLead(): bool
    {
        return $this->opportunities()
            ->whereIn('lead_status', [
                LeadCycleStatus::NotEnriched->value,
                LeadCycleStatus::Enriched->value,
            ])
            ->exists();
    }
}
