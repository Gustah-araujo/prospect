<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $whatsapp_conversation_id
 * @property string $message_key
 * @property bool $from_me
 * @property string $body
 * @property string|null $media_type
 * @property string|null $status
 * @property Carbon $message_timestamp
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property WhatsappConversation $conversation
 */
#[Fillable([
    'whatsapp_conversation_id',
    'message_key',
    'from_me',
    'body',
    'media_type',
    'status',
    'message_timestamp',
])]
class WhatsappMessage extends Model
{
    /** @use HasFactory<Factory<WhatsappMessage>> */
    use HasFactory, HasUuids;

    /**
     * The conversation the message belongs to. The foreign key is explicit
     * because the relation name (`conversation`) does not match the column
     * (`whatsapp_conversation_id`) and would otherwise resolve to the
     * transcript `conversation_id` column.
     *
     * @return BelongsTo<WhatsappConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(WhatsappConversation::class, 'whatsapp_conversation_id');
    }

    protected function casts(): array
    {
        return [
            'from_me' => 'boolean',
            'message_timestamp' => 'datetime',
        ];
    }
}
