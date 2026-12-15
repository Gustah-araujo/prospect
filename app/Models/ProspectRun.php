<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ProspectRunStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property int $user_id
 * @property User $user
 * @property string $city
 * @property list<string> $keywords
 * @property array<string, mixed>|null $params
 * @property ProspectRunStatus $status
 * @property string|null $lat
 * @property string|null $lon
 * @property string|null $scraper_job_id
 * @property string|null $conversation_id
 * @property Carbon|null $next_check_at
 * @property int $imported_count
 * @property int $skipped_count
 * @property string|null $error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id',
    'city',
    'keywords',
    'params',
    'status',
    'lat',
    'lon',
    'scraper_job_id',
    'conversation_id',
    'next_check_at',
    'imported_count',
    'skipped_count',
    'error',
])]
class ProspectRun extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'params' => 'array',
            'status' => ProspectRunStatus::class,
            'next_check_at' => 'datetime',
            'imported_count' => 'integer',
            'skipped_count' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
