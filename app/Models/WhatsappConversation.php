<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WhatsappConversationStatus;
use Database\Factories\WhatsappConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $user_id
 * @property string $opportunity_id
 * @property string|null $contact_id
 * @property string $whatsapp_number_id
 * @property WhatsappConversationStatus $status
 * @property string $target_jid
 * @property string|null $conversation_id
 * @property string|null $summary
 * @property int $turn_count
 * @property Carbon|null $pending_since
 * @property string|null $decision_reason
 * @property Carbon|null $decided_at
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property User $user
 * @property Opportunity $opportunity
 * @property WhatsappNumber $whatsappNumber
 */
#[Fillable([
    'user_id',
    'opportunity_id',
    'contact_id',
    'whatsapp_number_id',
    'status',
    'target_jid',
    'conversation_id',
    'summary',
    'turn_count',
    'pending_since',
    'decision_reason',
    'decided_at',
    'started_at',
    'finished_at',
])]
class WhatsappConversation extends Model
{
    /** @use HasFactory<WhatsappConversationFactory> */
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

    /** @return BelongsTo<WhatsappNumber, $this> */
    public function whatsappNumber(): BelongsTo
    {
        return $this->belongsTo(WhatsappNumber::class);
    }

    /** @return HasMany<WhatsappMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class);
    }

    /**
     * Conversations still in progress: queued (waiting for the contact job)
     * or active (the agent is talking to the lead). Used to block a second
     * contact for the same lead and by the webhook to find the conversation
     * an inbound message belongs to.
     *
     * @param  Builder<WhatsappConversation>  $query
     * @return Builder<WhatsappConversation>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [
            WhatsappConversationStatus::Queued->value,
            WhatsappConversationStatus::Active->value,
        ]);
    }

    protected function casts(): array
    {
        return [
            'status' => WhatsappConversationStatus::class,
            'turn_count' => 'integer',
            'pending_since' => 'datetime',
            'decided_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
