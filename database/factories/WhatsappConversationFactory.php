<?php

namespace Database\Factories;

use App\Enums\WhatsappConversationStatus;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Models\WhatsappNumber;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsappConversation>
 */
class WhatsappConversationFactory extends Factory
{
    protected $model = WhatsappConversation::class;

    /**
     * Default state: an active conversation wired to a single owner. The lead
     * and the WhatsApp number hang from the conversation's user, which is what
     * the webhook and the contact service expect when resolving the user.
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'opportunity_id' => fn (array $attributes) => Opportunity::factory()
                ->forContact(Contact::factory()
                    ->state(['user_id' => $attributes['user_id']])
                    ->create())
                ->create()
                ->id,
            'contact_id' => fn (array $attributes) => Opportunity::query()
                ->whereKey($attributes['opportunity_id'])
                ->value('contact_id'),
            'whatsapp_number_id' => fn (array $attributes) => WhatsappNumber::factory()
                ->forUser(User::query()->whereKey((int) $attributes['user_id'])->firstOrFail())
                ->connected()
                ->create()
                ->id,
            'status' => WhatsappConversationStatus::Active,
            'target_jid' => '5511999999999',
            'conversation_id' => null,
            'summary' => null,
            'turn_count' => 0,
            'pending_since' => null,
            'decision_reason' => null,
            'decided_at' => null,
            'started_at' => null,
            'finished_at' => null,
        ];
    }

    /**
     * Conversation waiting for the contact job.
     */
    public function queued(): static
    {
        return $this->state(['status' => WhatsappConversationStatus::Queued]);
    }

    /**
     * Conversation with the agent talking to the lead.
     */
    public function active(): static
    {
        return $this->state(['status' => WhatsappConversationStatus::Active]);
    }

    /**
     * Conversation paused until a scheduled follow-up fires.
     */
    public function waitingfollowup(): static
    {
        return $this->state(['status' => WhatsappConversationStatus::WaitingFollowUp]);
    }

    /**
     * Conversation escalated to the human.
     */
    public function escalated(): static
    {
        return $this->state(['status' => WhatsappConversationStatus::Escalated]);
    }

    /**
     * Conversation rejected as not interested.
     */
    public function rejected(): static
    {
        return $this->state(['status' => WhatsappConversationStatus::Rejected]);
    }

    /**
     * Conversation whose turn failed.
     */
    public function failed(): static
    {
        return $this->state(['status' => WhatsappConversationStatus::Failed]);
    }

    /**
     * Attach the conversation to the given lead, mirroring its owner and a
     * connected WhatsApp number that also belongs to that owner.
     */
    public function forOpportunity(Opportunity $opportunity): static
    {
        return $this->for($opportunity)->state(fn () => [
            'user_id' => $opportunity->user_id,
            'contact_id' => $opportunity->contact_id,
            'whatsapp_number_id' => WhatsappNumber::factory()
                ->forUser(User::findOrFail($opportunity->user_id))
                ->connected()
                ->create()
                ->id,
        ]);
    }
}
