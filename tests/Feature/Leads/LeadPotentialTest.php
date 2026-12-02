<?php

declare(strict_types=1);

namespace Tests\Feature\Leads;

use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use App\Models\AgentConfig;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use App\Notifications\LeadMarkedPotential;
use App\Notifications\LeadMarkedPotentialEmail;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\PartialNotificationFake;
use Tests\TestCase;

/**
 * LEAD-04 (backend half): marking a qualified funnel card as Potencial
 * flags it, highlights it and creates the in-app database notification for
 * the owner — plus the queued e-mail twin (NOTIF-01); unmarking reverts the
 * flag without notifying. Same ownership/gate strategy as the transition
 * routes (404 scoping + `agent.config` gate).
 *
 * Also covers the T10 defensive guard: a plain funnel opportunity
 * (`lead_status` null) can never be pulled into the lead cycle.
 */
class LeadPotentialTest extends TestCase
{
    use RefreshDatabase;

    /**
     * User whose agent config is complete — required to pass the
     * `agent.config` read-only gate on mutation routes (CONF-03).
     */
    private function userWithCompletedConfig(): User
    {
        $user = User::factory()->create();

        AgentConfig::factory()->completed()->forUser($user)->create();

        return $user;
    }

    /**
     * A qualified lead already promoted to the funnel (where the Potencial
     * action lives on the card).
     */
    private function qualifiedLead(User $user): Opportunity
    {
        $contact = Contact::factory()->for($user)->create(['name' => 'Vera Vale']);

        return Opportunity::factory()->forContact($contact)->create([
            'stage' => OpportunityStage::New,
            'lead_status' => LeadCycleStatus::Qualified,
            'position' => 0,
        ]);
    }

    /**
     * Run a request that must be blocked by the agent-config gate and
     * assert the exact 403 status + pt-BR message.
     *
     * @param  callable(): TestResponse  $request
     */
    private function assertBlockedByAgentGate(callable $request): void
    {
        $this->withoutExceptionHandling();

        try {
            $request();
            $this->fail('Expected the agent-config gate to block the request with 403.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
            $this->assertSame('Configure o agente para liberar as ações do sistema.', $exception->getMessage());
        }
    }

    public function test_marking_a_qualified_lead_as_potential_flags_it_and_notifies_the_owner(): void
    {
        $user = $this->userWithCompletedConfig();
        $lead = $this->qualifiedLead($user);

        $response = $this->actingAs($user)
            ->post(route('leads.potential', $lead));

        $response->assertRedirect(route('funnel.index'));
        $response->assertSessionHas('success', 'Lead marcado como Potencial!');

        $this->assertDatabaseHas('opportunities', [
            'id' => $lead->id,
            'is_potential' => true,
        ]);

        // Database channel is sync — the notification row exists already,
        // carrying the lead (id + title) and the contact name (pt-BR data).
        $this->assertSame(1, $user->unreadNotifications()->count());

        $notification = $user->unreadNotifications()->first();

        $this->assertSame(LeadMarkedPotential::class, $notification?->type);
        $this->assertSame('Lead marcado como Potencial', $notification?->data['title']);
        $this->assertSame((string) $lead->id, $notification?->data['opportunity_id']);
        $this->assertSame('Vera Vale', $notification?->data['contact_name']);
        $this->assertSame(
            sprintf('O lead "%s" (Vera Vale) foi marcado como Potencial.', $lead->title),
            $notification?->data['body'],
        );

        // The CONF-02 bell badge picks the new notification up.
        $this->get(route('funnel.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('unread_notifications_count', 1));
    }

    /**
     * Partial notification fake (NOTIF-01): intercepts ONLY the queued
     * e-mail twin for assertSentTo — the sync database twin
     * (LeadMarkedPotential) keeps hitting the real channel. The framework
     * facade takes no class allow-list, so the partial behavior comes from
     * swapping a filtering fake in.
     */
    private function fakePotentialEmailOnly(): void
    {
        Notification::swap(new PartialNotificationFake(
            $this->app->make(NotificationDispatcher::class),
            [LeadMarkedPotentialEmail::class],
        ));
    }

    public function test_marking_a_lead_as_potential_also_queues_the_owner_email(): void
    {
        $this->fakePotentialEmailOnly();

        $user = $this->userWithCompletedConfig();
        $lead = $this->qualifiedLead($user);

        $this->actingAs($user)
            ->post(route('leads.potential', $lead))
            ->assertRedirect(route('funnel.index'));

        // The owner gets the queued e-mail on top of the in-app bell.
        Notification::assertSentTo($user, LeadMarkedPotentialEmail::class);

        // Partial fake: the database channel still wrote its real row.
        $this->assertSame(1, $user->unreadNotifications()->count());
        $this->assertSame(
            LeadMarkedPotential::class,
            $user->unreadNotifications()->first()?->type,
        );
    }

    public function test_the_potential_email_targets_the_funnel_in_pt_br(): void
    {
        $this->fakePotentialEmailOnly();

        $user = $this->userWithCompletedConfig();
        $lead = $this->qualifiedLead($user);

        $this->actingAs($user)
            ->post(route('leads.potential', $lead))
            ->assertRedirect(route('funnel.index'));

        Notification::assertSentTo(
            $user,
            LeadMarkedPotentialEmail::class,
            function (LeadMarkedPotentialEmail $notification) use ($user, $lead): bool {
                $mail = $notification->toMail($user);

                // pt-BR content: subject + lead title and contact name in
                // the intro line (same wording as the database payload).
                $this->assertSame('Lead marcado como Potencial', $mail->subject);
                $this->assertSame(
                    sprintf('O lead "%s" (Vera Vale) foi marcado como Potencial.', $lead->title),
                    $mail->introLines[0],
                );

                // Action button links the funnel board (Phase-1 actionUrl
                // assertion pattern).
                $this->assertSame('Ver no funil', $mail->actionText);
                $this->assertSame(route('funnel.index'), $mail->actionUrl);

                return true;
            },
        );
    }

    public function test_unmarking_a_potential_lead_reverts_the_flag_without_notifying(): void
    {
        $user = $this->userWithCompletedConfig();
        $lead = $this->qualifiedLead($user);
        $lead->forceFill(['is_potential' => true])->save();

        $response = $this->actingAs($user)
            ->delete(route('leads.unpotential', $lead));

        $response->assertRedirect(route('funnel.index'));
        $response->assertSessionHas('success', 'Lead desmarcado de Potencial!');

        $this->assertDatabaseHas('opportunities', [
            'id' => $lead->id,
            'is_potential' => false,
        ]);

        // Unmarking is a quiet revert — no notification is created.
        $this->assertSame(0, $user->notifications()->count());
    }

    public function test_user_cannot_mark_another_users_lead_as_potential(): void
    {
        $user = $this->userWithCompletedConfig();
        $foreignLead = $this->qualifiedLead(User::factory()->create());

        $this->actingAs($user)
            ->post(route('leads.potential', $foreignLead))
            ->assertNotFound();

        $this->assertDatabaseHas('opportunities', [
            'id' => $foreignLead->id,
            'is_potential' => false,
        ]);
        $this->assertSame(0, $user->notifications()->count());
    }

    public function test_user_cannot_unmark_another_users_lead(): void
    {
        $user = $this->userWithCompletedConfig();
        $owner = User::factory()->create();
        $foreignLead = $this->qualifiedLead($owner);
        $foreignLead->forceFill(['is_potential' => true])->save();

        $this->actingAs($user)
            ->delete(route('leads.unpotential', $foreignLead))
            ->assertNotFound();

        $this->assertDatabaseHas('opportunities', [
            'id' => $foreignLead->id,
            'is_potential' => true,
        ]);
    }

    public function test_marking_potential_is_forbidden_without_agent_config(): void
    {
        $user = User::factory()->create();
        $lead = $this->qualifiedLead($user);

        $this->assertBlockedByAgentGate(
            fn () => $this->actingAs($user)->post(route('leads.potential', $lead)),
        );

        $this->assertDatabaseHas('opportunities', [
            'id' => $lead->id,
            'is_potential' => false,
        ]);
        $this->assertSame(0, $user->notifications()->count());
    }

    /**
     * T10 debt: the transition guard for plain funnel cards
     * (`lead_status` null) — a common opportunity can never be pulled into
     * the lead cycle.
     */
    public function test_transition_on_a_plain_funnel_opportunity_is_rejected(): void
    {
        $user = $this->userWithCompletedConfig();
        $contact = Contact::factory()->for($user)->create();

        $plain = Opportunity::factory()->forContact($contact)->create([
            'stage' => OpportunityStage::Contacted,
            'position' => 0,
        ]);

        $this->actingAs($user)->patch(route('leads.transition', $plain), [
            'cycle_status' => 'enriquecido',
            'position' => 0,
        ])->assertInvalid(['cycle_status' => 'Somente leads podem ser movidos no ciclo.']);

        // Nothing changed: the card stays a plain funnel opportunity.
        $this->assertDatabaseHas('opportunities', [
            'id' => $plain->id,
            'lead_status' => null,
            'stage' => OpportunityStage::Contacted->value,
            'position' => 0,
        ]);
    }
}
