<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ProspectConfigFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Reusable prospecting configuration (city + niches + scraper params) shown
 * on the Agents screen and used to prefill/dispatch a ProspectRun.
 *
 * @property string $id
 * @property int $user_id
 * @property User $user
 * @property string|null $city
 * @property list<string>|null $keywords
 * @property array<string, mixed>|null $params
 */
#[Fillable(['user_id', 'city', 'keywords', 'params'])]
class ProspectConfig extends Model
{
    /** @use HasFactory<ProspectConfigFactory> */
    use HasFactory, HasUuids;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'params' => 'array',
        ];
    }
}
