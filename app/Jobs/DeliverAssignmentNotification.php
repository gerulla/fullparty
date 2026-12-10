<?php

namespace App\Jobs;

use App\Models\Activity;
use App\Models\NotificationEvent;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use App\Services\Runs\RunAccessService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class DeliverAssignmentNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly int $eventId,
        public readonly int $recipientId,
    ) {
        $this->afterCommit();
    }

    public function handle(NotificationService $notifications, RunAccessService $access): void
    {
        $event = NotificationEvent::find($this->eventId);
        $activity = $event ? Activity::find($event->payload['activity_id']) : null;
        if (! $activity) {
            return;
        }

        $recipient = $access->filterViewers($activity, User::whereKey($this->recipientId)->get())->first();
        if ($recipient) {
            $notifications->sendInAppNotifications($event, $recipient);
            $notifications->sendOffSiteNotifications($event, $recipient);
        }
    }
}
