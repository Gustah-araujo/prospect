<?php

declare(strict_types=1);

namespace App\Models;

use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Ai\Concerns\HasConversations;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $password
 * @property string|null $remember_token
 * @property string $theme
 * @property Carbon|null $email_verified_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    use HasConversations;

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    use MustVerifyEmailTrait;

    /** @return HasMany<Contact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }

    /** @return HasMany<Opportunity, $this> */
    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    /** @return HasMany<LeadSimulation, $this> */
    public function leadSimulations(): HasMany
    {
        return $this->hasMany(LeadSimulation::class);
    }

    /** @return HasOne<AgentConfig, $this> */
    public function agentConfig(): HasOne
    {
        return $this->hasOne(AgentConfig::class);
    }

    /** @return HasOne<ProspectConfig, $this> */
    public function prospectConfig(): HasOne
    {
        return $this->hasOne(ProspectConfig::class);
    }

    /** @return HasMany<ProspectRun, $this> */
    public function prospectRuns(): HasMany
    {
        return $this->hasMany(ProspectRun::class);
    }

    /** @return HasMany<WhatsappNumber, $this> */
    public function whatsappNumbers(): HasMany
    {
        return $this->hasMany(WhatsappNumber::class);
    }

    /** @return HasMany<LeadEnrichmentRun, $this> */
    public function leadEnrichmentRuns(): HasMany
    {
        return $this->hasMany(LeadEnrichmentRun::class);
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Send the e-mail verification notification on the queue (TD5).
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmail);
    }

    /**
     * Send the password reset notification on the queue (TD5).
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPassword($token));
    }
}
