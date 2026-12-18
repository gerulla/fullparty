<?php

namespace App\Jobs;

use App\Models\WebPushSubscription;
use App\Services\Notifications\WebPushDispatcher;
use App\Services\Notifications\WebPushSender;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class SendWebPushPreview implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $subscriptionId, public readonly int $userId) {}

    public function handle(WebPushSender $sender): void
    {
        $device = WebPushSubscription::where('user_id', $this->userId)->find($this->subscriptionId);
        if ($device && WebPushDispatcher::configured()) {
            $sender->send(
                $device,
                __('settings.push.test_title', [], $device->locale),
                __('settings.push.test_body', [], $device->locale),
                route('settings', ['locale' => $device->locale, 'section' => 'notifications'], false),
            );
        }
    }
}
