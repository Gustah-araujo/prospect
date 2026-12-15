<?php

declare(strict_types=1);

namespace Tests\Feature\Leads;

use App\Enums\LeadCycleStatus;
use App\Models\AgentConfig;
use App\Models\Contact;
use App\Models\Opportunity;
use App\Models\User;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LeadCycleModelTest extends TestCase
{
    public function test_lead_cycle_status_has_ptbr_labels_and_terminal_semantics(): void
    {
        $this->assertSame('nao_enriquecido', LeadCycleStatus::NotEnriched->value);
        $this->assertSame('enriquecido', LeadCycleStatus::Enriched->value);
        $this->assertSame('qualificado', LeadCycleStatus::Qualified->value);
        $this->assertSame('reprovado', LeadCycleStatus::Rejected->value);

        $this->assertSame('Não enriquecido', LeadCycleStatus::NotEnriched->label());
        $this->assertSame('Enriquecido', LeadCycleStatus::Enriched->label());
        $this->assertSame('Qualificado', LeadCycleStatus::Qualified->label());
        $this->assertSame('Reprovado', LeadCycleStatus::Rejected->label());

        $this->assertFalse(LeadCycleStatus::NotEnriched->isTerminal());
        $this->assertFalse(LeadCycleStatus::Enriched->isTerminal());
        $this->assertTrue(LeadCycleStatus::Qualified->isTerminal());
        $this->assertTrue(LeadCycleStatus::Rejected->isTerminal());
    }

    public function test_for_board_excludes_pre_qualification_leads(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $contact = Contact::factory()->for($user)->create();
        $otherContact = Contact::factory()->for($other)->create();

        $common = Opportunity::factory()->forContact($contact)->create([
            'title' => 'Oportunidade comum',
            'stage' => 'new',
            'position' => 0,
        ]);
        $qualified = Opportunity::factory()->forContact($contact)->create([
            'title' => 'Lead promovido',
            'stage' => 'new',
            'position' => 1,
            'lead_status' => LeadCycleStatus::Qualified,
        ]);
        Opportunity::factory()->forContact($contact)->create([
            'title' => 'Lead não enriquecido',
            'lead_status' => LeadCycleStatus::NotEnriched,
        ]);
        Opportunity::factory()->forContact($contact)->create([
            'title' => 'Lead enriquecido',
            'lead_status' => LeadCycleStatus::Enriched,
        ]);
        Opportunity::factory()->forContact($otherContact)->create([
            'title' => 'Qualificado alheio',
            'lead_status' => LeadCycleStatus::Qualified,
        ]);

        $board = Opportunity::query()->forBoard($user)->get();

        $this->assertSame(
            [$common->id, $qualified->id],
            $board->pluck('id')->values()->all(),
        );
        $this->assertNull($board->get(0)->lead_status);
        $this->assertSame(LeadCycleStatus::Qualified, $board->get(1)->lead_status);
        $this->assertFalse($board->get(0)->is_potential);
    }

    public function test_for_leads_board_returns_own_pre_qualification_leads_only(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $contact = Contact::factory()->for($user)->create(['name' => 'Ana Ativa']);
        $deletedContact = Contact::factory()->for($user)->create(['name' => 'Bruno Removido']);
        $deletedContact->delete();

        $enriched = Opportunity::factory()->forContact($deletedContact)->create([
            'title' => 'Lead do contato removido',
            'lead_status' => LeadCycleStatus::Enriched,
            'position' => 0,
        ]);
        $notEnrichedFirst = Opportunity::factory()->forContact($contact)->create([
            'title' => 'Lead novo 0',
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 0,
        ]);
        $notEnrichedSecond = Opportunity::factory()->forContact($contact)->create([
            'title' => 'Lead novo 1',
            'lead_status' => LeadCycleStatus::NotEnriched,
            'position' => 1,
        ]);
        $rejected = Opportunity::factory()->forContact($contact)->create([
            'title' => 'Lead reprovado',
            'lead_status' => LeadCycleStatus::Rejected,
            'position' => 0,
        ]);

        // Common (null) opportunities stay out of the leads view; a promoted
        // lead stays in it as qualificado (read-only decision record).
        Opportunity::factory()->forContact($contact)->create(['title' => 'Comum']);
        $promoted = Opportunity::factory()->forContact($contact)->create([
            'title' => 'Promovido',
            'lead_status' => LeadCycleStatus::Qualified,
        ]);

        // Another user's lead stays out.
        $otherContact = Contact::factory()->for($other)->create();
        Opportunity::factory()->forContact($otherContact)->create([
            'title' => 'Lead alheio',
            'lead_status' => LeadCycleStatus::NotEnriched,
        ]);

        $leads = Opportunity::query()->forLeadsBoard($user)->get();

        // Alphabetical lead_status order (enriquecido, nao_enriquecido,
        // qualificado, reprovado) with position tiebreak inside each status.
        $this->assertSame(
            [
                $enriched->id,
                $notEnrichedFirst->id,
                $notEnrichedSecond->id,
                $promoted->id,
                $rejected->id,
            ],
            $leads->pluck('id')->values()->all(),
        );

        // The contact is eager-loaded without the soft-deleting scope so the
        // card keeps showing the name even after the contact is removed.
        $this->assertTrue($leads->get(0)->relationLoaded('contact'));
        $this->assertSame('Bruno Removido', $leads->get(0)->contact->name);
    }

    public function test_agent_config_factory_default_is_incomplete_and_completed_state_fills_identity(): void
    {
        // agent_configs is 1:1 with users (unique user_id), so each config
        // gets its own owner.
        $incompleteOwner = User::factory()->create();
        $incomplete = AgentConfig::factory()->for($incompleteOwner)->create();

        $this->assertTrue($incomplete->user->is($incompleteOwner));
        $this->assertNull($incomplete->service_description);
        $this->assertNull($incomplete->niches);
        $this->assertNull($incomplete->tone_summary);
        $this->assertNull($incomplete->config_completed_at);

        $completed = AgentConfig::factory()->for(User::factory())->completed()->create();

        $this->assertSame('Criação de sites institucionais para pequenos negócios.', $completed->service_description);
        $this->assertSame('Clínicas, restaurantes e escritórios de advocacia.', $completed->niches);
        $this->assertSame('Consultivo, direto e sem jargão técnico.', $completed->tone_summary);
        $this->assertInstanceOf(Carbon::class, $completed->config_completed_at);

        // The json column is cast to an array of style examples.
        $withExamples = AgentConfig::factory()->for(User::factory())->create([
            'style_examples' => [
                ['scenario' => 'Lead pedindo preço', 'response' => 'Resposta no tom consultivo.'],
            ],
        ]);
        $this->assertSame(
            [
                ['scenario' => 'Lead pedindo preço', 'response' => 'Resposta no tom consultivo.'],
            ],
            $withExamples->style_examples,
        );
    }

    public function test_database_notification_can_be_sent_via_the_notification_facade(): void
    {
        $user = User::factory()->create();

        Notification::send($user, new class extends BaseNotification
        {
            /** @return list<string> */
            public function via(object $notifiable): array
            {
                return ['database'];
            }

            /** @return array<string, mixed> */
            public function toArray(object $notifiable): array
            {
                return ['title' => 'Lead marcado como potencial'];
            }
        });

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $user->id,
        ]);

        $notifications = $user->notifications;
        $this->assertCount(1, $notifications);

        $stored = $notifications->first();
        $this->assertSame('Lead marcado como potencial', $stored->data['title']);
        $this->assertNull($stored->read_at);
        $this->assertCount(1, $user->unreadNotifications);
    }
}
