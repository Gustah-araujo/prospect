<?php

namespace Database\Factories;

use App\Enums\WhatsappScheduledMessageKind;
use App\Enums\WhatsappScheduledMessageStatus;
use App\Models\Opportunity;
use App\Models\WhatsappConversation;
use App\Models\WhatsappScheduledMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsappScheduledMessage>
 */
class WhatsappScheduledMessageFactory extends Factory
{
    protected $model = WhatsappScheduledMessage::class;

    public function definition(): array
    {
        return [
            'user_id' => Opportunity::factory()->create()->user_id,
            'opportunity_id' => Opportunity::factory(),
            'whatsapp_conversation_id' => WhatsappConversation::factory(),
            'kind' => WhatsappScheduledMessageKind::FollowUp,
            'prompt' => 'Faça um follow-up com este lead.',
            'run_at' => now()->addDay(),
            'status' => WhatsappScheduledMessageStatus::Scheduled,
        ];
    }
}
