<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WhatsappIntegration;
use App\Enums\WhatsappNumberStatus;
use Database\Factories\WhatsappNumberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $user_id
 * @property User $user
 * @property string $label
 * @property string $instance_name
 * @property WhatsappIntegration $integration
 * @property WhatsappNumberStatus $status
 * @property string|null $remote_number
 * @property Carbon|null $connected_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'label', 'instance_name', 'integration', 'status', 'remote_number', 'connected_at'])]
class WhatsappNumber extends Model
{
    /** @use HasFactory<WhatsappNumberFactory> */
    use HasFactory, HasUuids;

    protected function casts(): array
    {
        return [
            'integration' => WhatsappIntegration::class,
            'status' => WhatsappNumberStatus::class,
            'connected_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
