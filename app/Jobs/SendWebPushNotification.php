<?php

namespace App\Jobs;

use App\Models\NotificationEvent;
use App\Models\SystemNotificationBroadcast;
use App\Models\UserNotification;
use App\Models\WebPushSubscription;
use App\Services\Notifications\NotificationMessageRenderer;
use App\Services\Notifications\NotificationPreferenceResolver;
use App\Services\Notifications\WebPushDispatcher;
use App\Services\Notifications\WebPushSender;
use App\Support\Notifications\NotificationPreferenceChannel;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendWebPushNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public readonly int $subscriptionId,
        public readonly int $eventId,
        public readonly ?int $notificationId = null,
        public readonly ?int $broadcastId = null,
    ) {}

    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(NotificationPreferenceResolver $preferences, NotificationMessageRenderer $renderer, WebPushSender $sender): void
    {
        $device = WebPushSubscription::with('user')->find($this->subscriptionId);
        $event = NotificationEvent::find($this->eventId);
        if (! $device?->user || ! $event || ! WebPushDispatcher::configured()
            || ! $preferences->wants($device->user, $event, NotificationPreferenceChannel::IN_APP)) {
            return;
        }

        if ($this->broadcastId !== null) {
            if (! SystemNotificationBroadcast::whereKey($this->broadcastId)->where('notification_event_id', $event->id)
                ->whereDoesntHave('reads', fn ($query) => $query->where('user_id', $device->user_id))->exists()) {
                return;
            }
            $url = route('account.notifications.broadcasts.open', ['locale' => $device->locale, 'broadcast' => $this->broadcastId], false);
        } else {
            // An aggregate may already represent a newer event by the time the job runs.
            if (! UserNotification::whereKey($this->notificationId)->where('user_id', $device->user_id)
                ->where('notification_event_id', $event->id)->whereNull('read_at')->exists()) {
                return;
            }
            $url = route('account.notifications.open', ['locale' => $device->locale, 'notification' => $this->notificationId], false);
        }

        $message = $renderer->render($event, $device->user, $device->locale);
        $sender->send($device, $message['subject'], $message['body'] ?? '', $url);
    }
}
