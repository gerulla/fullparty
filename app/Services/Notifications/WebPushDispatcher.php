<?php

namespace App\Services\Notifications;

use App\Jobs\SendWebPushNotification;
use App\Models\SystemNotificationBroadcast;
use App\Models\UserNotification;
use App\Models\WebPushSubscription;
use App\Support\Notifications\NotificationPreferenceChannel;

class WebPushDispatcher
{
    public function __construct(private readonly NotificationPreferenceResolver $preferences) {}

    public static function configured(): bool
    {
        return filled(config('services.web_push.public_key'))
            && filled(config('services.web_push.private_key'))
            && filled(config('services.web_push.subject'));
    }

    public function inbox(UserNotification $notification): void
    {
        if (! self::configured()) {
            return;
        }

        foreach (WebPushSubscription::where('user_id', $notification->user_id)->pluck('id') as $id) {
            SendWebPushNotification::dispatch($id, $notification->notification_event_id, $notification->id)->afterCommit();
        }
    }

    public function broadcast(SystemNotificationBroadcast $broadcast, int $firstUser, int $lastUser): void
    {
        if (! self::configured()) {
            return;
        }

        $event = $broadcast->notificationEvent;
        WebPushSubscription::with('user')->whereBetween('user_id', [$firstUser, $lastUser])
            ->where('created_at', '<=', $broadcast->created_at)
            ->select(['id', 'user_id'])->eachById(function (WebPushSubscription $subscription) use ($broadcast, $event) {
                if ($this->preferences->wants($subscription->user, $event, NotificationPreferenceChannel::IN_APP)) {
                    SendWebPushNotification::dispatch($subscription->id, $event->id, broadcastId: $broadcast->id)->afterCommit();
                }
            });
    }
}
