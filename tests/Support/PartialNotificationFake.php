<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Contracts\Notifications\Dispatcher as NotificationDispatcher;
use Illuminate\Support\Testing\Fakes\NotificationFake;

/**
 * Partial notification fake: only the given notification classes are
 * intercepted (recorded for assertSentTo); everything else passes through
 * to the real dispatcher, so sync channels such as the database one keep
 * writing their real rows.
 *
 * Laravel's Notification::fake() is all-or-nothing in this version (the
 * facade signature takes no class allow-list), while NOTIF-01 needs the
 * queued e-mail twin faked with the LeadMarkedPotential database twin
 * still real. Swap it in via Notification::swap() BEFORE resolving the
 * real dispatcher, so the pass-through target stays the ChannelManager.
 */
class PartialNotificationFake extends NotificationFake
{
    /**
     * @param  list<class-string>  $only
     */
    public function __construct(
        private readonly NotificationDispatcher $dispatcher,
        private readonly array $only,
    ) {}

    public function send($notifiables, $notification): void
    {
        if ($this->shouldFake($notification)) {
            parent::send($notifiables, $notification);

            return;
        }

        $this->dispatcher->send($notifiables, $notification);
    }

    public function sendNow($notifiables, $notification, ?array $channels = null): void
    {
        if ($this->shouldFake($notification)) {
            parent::sendNow($notifiables, $notification, $channels);

            return;
        }

        $this->dispatcher->sendNow($notifiables, $notification, $channels);
    }

    private function shouldFake(mixed $notification): bool
    {
        return in_array($notification::class, $this->only, true);
    }
}
