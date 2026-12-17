<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\OpportunityContactFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $opportunity_id
 * @property string $contact_id
 * @property string $role
 * @property bool $is_primary
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Opportunity $opportunity
 * @property Contact $contact
 */
#[Fillable(['opportunity_id', 'contact_id', 'role', 'is_primary'])]
class OpportunityContact extends Model
{
    /** @use HasFactory<OpportunityContactFactory> */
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

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }
}
