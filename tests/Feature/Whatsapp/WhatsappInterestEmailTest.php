<?php

declare(strict_types=1);

namespace Tests\Feature\Whatsapp;

use App\Enums\LeadCycleStatus;
use App\Enums\OpportunityStage;
use App\Enums\WhatsappConversationStatus;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use App\Models\WhatsappConversation;
use App\Notifications\LeadMarkedPotential;
use App\Notifications\WhatsappInterestEmail;
use App\Services\EvolutionClient;
use App\Services\WhatsappConversationService;
use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Support\PartialNotificationFake;
use Tests\TestCase;

/**
 * NOTIF-02: escalating a WhatsApp conversation queues a pt-BR e-mail to the
 * lead owner — the e-mail twin of the in-app `LeadMarkedPotential` bell,
 * which stays intact. The partial fake intercepts the queued e-mails (the
 * framework facade takes no class allow-list) while the sync database
 * channel still writes its real row.
 */
class WhatsappInterestEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.evolution.fake' => true,
            'whatsapp.fake' => true,
            'whatsapp.phone_override' => null,
        ]);

        EvolutionClient::fakeReset();
    }

    /**
     * An active conversation over a qualified lead, owned by the user who
     * must receive the e-mail.
     */
    private function activeConversation(User $user): WhatsappConversation
    {
        $lead = Opportunity::factory()
            ->forContact(Contact::factory()->for($user)->create([
                'name' => 'Vera Vale',
                'phone' => '5511988887777',
            ]))
            ->create([
                'stage' => OpportunityStage::New,
                'lead_status' => LeadCycleStatus::Qualified,
                'position' => 0,
            ]);

        return WhatsappConversation::factory()->forOpportunity($lead)->create([
            'status' => WhatsappConversationStatus::Active,
        ]);
    }

    /**
     * Intercept the queued interest e-mail while the sync database twin goes
     * through to the real dispatcher. The generic `LeadMarkedPotentialEmail`
     * is suppressed on the WhatsApp escalation path.
     */
    private function fakeQueuedEmailsOnly(): void
    {
        Notification::swap(new PartialNotificationFake(
            $this->app->make(NotificationDispatcher::class),
            [WhatsappInterestEmail::class],
        ));
    }

    public function test_escalating_a_conversation_queues_the_owner_interest_email(): void
    {
        $this->fakeQueuedEmailsOnly();

        $user = User::factory()->create();
        $conversation = $this->activeConversation($user);

        app(WhatsappConversationService::class)->escalate(
            $conversation->opportunity,
            'O lead demonstrou interesse.',
        );

        // The owner gets the queued e-mail, and the lead is escalated.
        Notification::assertSentTo($user, WhatsappInterestEmail::class);
        $this->assertSame(
            WhatsappConversationStatus::Escalated,
            $conversation->refresh()->status,
        );
    }

    public function test_the_interest_email_targets_the_funnel_in_pt_br(): void
    {
        $this->fakeQueuedEmailsOnly();

        $user = User::factory()->create();
        $conversation = $this->activeConversation($user);
        $lead = $conversation->opportunity;

        app(WhatsappConversationService::class)->escalate($lead, 'O lead demonstrou interesse.');

        Notification::assertSentTo(
            $user,
            WhatsappInterestEmail::class,
            function (WhatsappInterestEmail $notification) use ($user, $lead): bool {
                $mail = $notification->toMail($user);

                // pt-BR content: subject, contact name + opportunity title,
                // and the funnel action link.
                $this->assertSame('Lead demonstrou interesse no WhatsApp', $mail->subject);
                $this->assertSame(
                    sprintf(
                        'O lead "%s" (%s) demonstrou interesse no WhatsApp e foi marcado como Potencial.',
                        $lead->title,
                        'Vera Vale',
                    ),
                    $mail->introLines[0],
                );
                $this->assertSame('Ver no funil', $mail->actionText);
                $this->assertSame(route('funnel.index'), $mail->actionUrl);

                return true;
            },
        );
    }

    public function test_escalation_still_creates_the_database_notification(): void
    {
        $this->fakeQueuedEmailsOnly();

        $user = User::factory()->create();
        $conversation = $this->activeConversation($user);

        app(WhatsappConversationService::class)->escalate(
            $conversation->opportunity,
            'O lead demonstrou interesse.',
        );

        // Partial fake: the sync database channel still wrote its real row.
        $this->assertSame(1, $user->unreadNotifications()->count());
        $this->assertSame(
            LeadMarkedPotential::class,
            $user->unreadNotifications()->first()?->type,
        );

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $conversation->user_id,
            'type' => LeadMarkedPotential::class,
        ]);
    }
}
