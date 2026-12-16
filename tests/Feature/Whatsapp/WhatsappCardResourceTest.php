<?php

declare(strict_types=1);

namespace Tests\Feature\Whatsapp;

use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\WhatsappConversation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * T5: the funnel card payload carries the nested WhatsApp conversation and
 * the shared override flag the "Contactar" button/badges are gated on.
 */
class WhatsappCardResourceTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A qualified funnel lead owned by the given user, with a phone so the
     * contact action has a destination.
     */
    private function qualifiedLead(User $user): Opportunity
    {
        return Opportunity::factory()
            ->forContact(Contact::factory()->for($user)->create([
                'phone' => '5511988887777',
            ]))
            ->create([
                'stage' => OpportunityStage::New,
                'lead_status' => LeadCycleStatus::Qualified,
                'position' => 0,
            ]);
    }

    public function test_funnel_page_still_renders(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('funnel.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Funnel/Index', false));
    }

    public function test_board_exposes_the_nested_whatsapp_conversation(): void
    {
        $user = User::factory()->create();
        $lead = $this->qualifiedLead($user);

        WhatsappConversation::factory()
            ->forOpportunity($lead)
            ->active()
            ->create([
                'decision_reason' => null,
                'decided_at' => null,
            ]);

        $this->actingAs($user)
            ->get(route('funnel.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Funnel/Index', false)
                ->where('opportunities.0.id', (string) $lead->id)
                ->where('opportunities.0.whatsapp_conversation.status', 'active')
                ->where('opportunities.0.whatsapp_conversation.decision_reason', null)
                ->where('opportunities.0.whatsapp_conversation.decided_at', null));
    }

    public function test_conversation_resource_exposes_the_decision_reason_and_timestamp(): void
    {
        $user = User::factory()->create();
        $lead = $this->qualifiedLead($user);
        $decidedAt = '2026-12-16 10:30:00';

        WhatsappConversation::factory()
            ->forOpportunity($lead)
            ->escalated()
            ->create([
                'decision_reason' => 'Lead pediu proposta',
                'decided_at' => $decidedAt,
            ]);

        $this->actingAs($user)
            ->get(route('funnel.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('opportunities.0.whatsapp_conversation.status', 'escalated')
                ->where('opportunities.0.whatsapp_conversation.decision_reason', 'Lead pediu proposta')
                ->where(
                    'opportunities.0.whatsapp_conversation.decided_at',
                    Carbon::parse($decidedAt)->toISOString(),
                ));
    }

    public function test_board_exposes_a_null_conversation_for_uncontacted_leads(): void
    {
        $user = User::factory()->create();
        $lead = $this->qualifiedLead($user);

        $this->actingAs($user)
            ->get(route('funnel.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('opportunities.0.id', (string) $lead->id)
                ->where('opportunities.0.whatsapp_conversation', null));
    }

    public function test_shared_whatsapp_prop_flags_the_configured_phone_override(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('funnel.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('whatsapp.phone_override_configured', false));

        config(['whatsapp.phone_override' => '5511900001111']);

        $this->actingAs($user)
            ->get(route('funnel.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('whatsapp.phone_override_configured', true));
    }
}
