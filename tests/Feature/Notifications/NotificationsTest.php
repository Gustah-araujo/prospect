<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Services\AgentConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * LEAD-04 (in-app half): the notifications page lists the owner's
 * notifications unread-first, and mark-read/read-all keep working in the
 * read-only mode — the routes are deliberately OUTSIDE the `agent.config`
 * gate (reading notifications is not a business write).
 */
class NotificationsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Seed one database notification straight on the owner's relation
     * (same channel the LeadMarkedPotential notification uses).
     *
     * @param  array{title?: string, read_at?: Carbon|null, created_at?: Carbon}  $attributes
     */
    private function seedNotification(User $user, array $attributes = []): string
    {
        $notification = $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'testing',
            'data' => [
                'title' => $attributes['title'] ?? 'Notificação de teste',
                'body' => 'Notificação criada pelo teste.',
            ],
            'read_at' => $attributes['read_at'] ?? null,
            'created_at' => $attributes['created_at'] ?? now(),
        ]);

        return (string) $notification->id;
    }

    public function test_notifications_screen_can_be_rendered_with_an_empty_state(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Notifications/Index', false)
                ->has('unread', 0)
                ->has('read', 0));
    }

    public function test_notifications_screen_lists_unread_first_then_recent_read(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $unreadNewer = $this->seedNotification($user, [
            'title' => 'Não lida nova',
            'created_at' => now()->subMinutes(5),
        ]);
        $unreadOlder = $this->seedNotification($user, [
            'title' => 'Não lida antiga',
            'created_at' => now()->subHours(2),
        ]);
        $readNewer = $this->seedNotification($user, [
            'title' => 'Lida nova',
            'read_at' => now()->subMinutes(10),
            'created_at' => now()->subHours(3),
        ]);
        $this->seedNotification($user, [
            'title' => 'Lida antiga',
            'read_at' => now()->subDays(1),
            'created_at' => now()->subDays(4),
        ]);

        // Never visible: another user's notification.
        $this->seedNotification($other, ['title' => 'De outro usuário']);

        $this->actingAs($user)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Notifications/Index', false)
                // Unread first, newest first.
                ->has('unread', 2)
                ->where('unread.0.id', $unreadNewer)
                ->where('unread.0.data.title', 'Não lida nova')
                ->where('unread.0.read_at', null)
                ->where('unread.1.id', $unreadOlder)
                // Then the recent read ones, newest first.
                ->has('read', 2)
                ->where('read.0.id', $readNewer)
                ->where('read.0.data.title', 'Lida nova')
                ->where('read.1.data.title', 'Lida antiga'));
    }

    public function test_marking_a_notification_as_read_redirects_and_updates_the_badge(): void
    {
        $user = User::factory()->create();
        $notificationId = $this->seedNotification($user);

        $response = $this->actingAs($user)
            ->post(route('notifications.read', ['notification' => $notificationId]));

        $response->assertRedirect(route('notifications.index'));
        $response->assertSessionHas('success', 'Notificação marcada como lida!');

        $this->assertSame(0, $user->unreadNotifications()->count());
        $this->assertDatabaseHas('notifications', [
            'id' => $notificationId,
            'notifiable_id' => $user->id,
        ]);
        $this->assertNotNull(
            $user->notifications()->whereKey($notificationId)->first()?->read_at,
        );

        // The shared bell badge drops to zero on the next render.
        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('unread_notifications_count', 0)
                ->has('unread', 0)
                ->has('read', 1));
    }

    public function test_user_cannot_mark_another_users_notification_as_read(): void
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $notificationId = $this->seedNotification($owner);

        $this->actingAs($user)
            ->post(route('notifications.read', ['notification' => $notificationId]))
            ->assertNotFound();

        $this->assertSame(1, $owner->unreadNotifications()->count());
    }

    public function test_marking_all_notifications_as_read_clears_the_unread_badge(): void
    {
        $user = User::factory()->create();
        $this->seedNotification($user, ['title' => 'Primeira']);
        $this->seedNotification($user, ['title' => 'Segunda']);
        $this->seedNotification($user, ['title' => 'Terceira']);

        $response = $this->actingAs($user)
            ->post(route('notifications.read-all'));

        $response->assertRedirect(route('notifications.index'));
        $response->assertSessionHas('success', 'Todas as notificações foram lidas!');

        $this->assertSame(0, $user->unreadNotifications()->count());

        // Everything moved to the read list and the badge is empty.
        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('unread_notifications_count', 0)
                ->has('unread', 0)
                ->has('read', 3));
    }

    /**
     * Spec edge case: while the agent config is pending (read-only mode),
     * reading notifications stays allowed — the notification routes are
     * intentionally outside the `agent.config` gate.
     */
    public function test_notification_routes_stay_available_while_the_agent_config_is_pending(): void
    {
        $user = User::factory()->create();
        $this->assertFalse(AgentConfigService::isComplete($user));

        $notificationId = $this->seedNotification($user);

        $this->actingAs($user)
            ->post(route('notifications.read', ['notification' => $notificationId]))
            ->assertRedirect(route('notifications.index'));

        $this->seedNotification($user);
        $this->actingAs($user)
            ->post(route('notifications.read-all'))
            ->assertRedirect(route('notifications.index'));

        $this->assertSame(0, $user->unreadNotifications()->count());
    }
}
