<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\OpportunityNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One entry of the lead's dossier: what the agent did, what is pending and
 * what it learned. The agent appends to it and reads it back as memory on the
 * next turn (including a follow-up days later); the owner sees the thread.
 *
 * @property string $id
 * @property int $user_id
 * @property string $opportunity_id
 * @property string $author
 * @property string $body
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Opportunity $opportunity
 * @property User $user
 */
#[Fillable(['user_id', 'opportunity_id', 'author', 'body'])]
class OpportunityNote extends Model
{
    /** Author values. */
    public const AUTHOR_AGENT = 'agent';

    public const AUTHOR_SYSTEM = 'system';

    public const AUTHOR_USER = 'user';

    /** @use HasFactory<OpportunityNoteFactory> */
    use HasFactory, HasUuids;

    /** @return BelongsTo<Opportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
