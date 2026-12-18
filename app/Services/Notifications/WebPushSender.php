<?php

namespace App\Services\Notifications;

use App\Models\WebPushSubscription;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use RuntimeException;

final class WebPushSender
{
    public function send(WebPushSubscription $device, string $title, string $body, string $url): void
    {
        $payload = json_encode([
            'title' => mb_substr($title, 0, 100),
            'body' => mb_substr($body, 0, 220),
            'url' => $url,
            'tag' => 'fullparty-'.$url,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $report = app(WebPush::class)->sendOneNotification(
            Subscription::create($device->subscription + ['contentEncoding' => 'aes128gcm']),
            $payload,
        );
        if ($report->isSubscriptionExpired()) {
            $device->delete();
        } elseif (! $report->isSuccess()) {
            // Push endpoint URLs are capabilities. Keep them out of failed job logs.
            throw new RuntimeException('Web Push delivery failed ('.($report->getResponse()?->getStatusCode() ?? 'connection error').').');
        }
    }
}
