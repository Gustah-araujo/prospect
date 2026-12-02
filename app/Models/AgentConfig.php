<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\AgentConfigFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $user_id
 * @property string|null $service_description
 * @property string|null $niches
 * @property string|null $tone_summary
 * @property array<int, array{id: string, scenario: string, response: string}>|null $style_examples
 * @property string|null $onboarding_conversation_id
 * @property string|null $adjustment_conversation_id
 * @property Carbon|null $config_completed_at
 * @property Carbon|null $chat_pending_since
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'service_description', 'niches', 'tone_summary', 'style_examples', 'onboarding_conversation_id', 'adjustment_conversation_id', 'config_completed_at', 'chat_pending_since'])]
class AgentConfig extends Model
{
    /** @use HasFactory<AgentConfigFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'style_examples' => 'array',
            'config_completed_at' => 'datetime',
            'chat_pending_since' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
