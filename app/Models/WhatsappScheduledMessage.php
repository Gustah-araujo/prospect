<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WhatsappScheduledMessageKind;
use App\Enums\WhatsappScheduledMessageStatus;
use Database\Factories\WhatsappScheduledMessageFactory;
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
 * @property string|null $whatsapp_conversation_id
 * @property WhatsappScheduledMessageKind $kind
 * @property string $prompt
 * @property Carbon $run_at
 * @property WhatsappScheduledMessageStatus $status
 * @property string|null $error
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Opportunity $opportunity
 * @property Contact|null $contact
 * @property WhatsappConversation|null $conversation
 */
#[Fillable([
    'user_id',
    'opportunity_id',
    'contact_id',
    'whatsapp_conversation_id',
    'kind',
    'prompt',
    'run_at',
    'status',
    'error',
    'sent_at',
])]
class WhatsappScheduledMessage extends Model
{
    /** @use HasFactory<WhatsappScheduledMessageFactory> */
    use HasFactory, HasUuids;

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

    /** @return BelongsTo<WhatsappConversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(WhatsappConversation::class, 'whatsapp_conversation_id');
    }

    /**
     * Messages whose time has come and were never sent.
     *
     * @param  Builder<WhatsappScheduledMessage>  $query
     * @return Builder<WhatsappScheduledMessage>
     */
    public function scopeDue(Builder $query): Builder
    {
        return $query
            ->where('status', WhatsappScheduledMessageStatus::Scheduled->value)
            ->where('run_at', '<=', now());
    }

    protected function casts(): array
    {
        return [
            'kind' => WhatsappScheduledMessageKind::class,
            'status' => WhatsappScheduledMessageStatus::class,
            'run_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }
}
