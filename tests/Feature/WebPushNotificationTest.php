<?php

use App\Jobs\SendWebPushNotification;
use App\Jobs\SendWebPushPreview;
use App\Models\SystemNotificationBroadcast;
use App\Models\User;
use App\Models\WebPushSubscription;
use App\Services\Notifications\NotificationService;
use App\Services\Notifications\WebPushDispatcher;
use App\Support\Notifications\NotificationCategory;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\WebPush;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.web_push' => ['public_key' => 'public', 'private_key' => 'private', 'subject' => 'https://fullparty.test']]);
    $this->subscription = [
        'endpoint' => 'https://fcm.googleapis.com/fcm/send/test-device',
        'keys' => ['p256dh' => 'BNohwihSsm74Z7wkC_O-X523yb3JruHFt65OvweXT_RRz_3Vx_IK7ObX-SFGSYKWbMmMdRvpULeGZ54d0MvUlDI', 'auth' => 'AAAAAAAAAAAAAAAAAAAAAA'],
    ];
});

it('binds a subscription to its account and removes it when this browser signs out', function () {
    $owner = User::factory()->create();
    $this->actingAs($owner)->postJson(route('settings.push.store'), array_merge($this->subscription, [
        'endpoint' => 'https://example.com/notifications',
    ]))->assertUnprocessable();
    $this->postJson(route('settings.push.store'), $this->subscription)->assertOk();
    $this->postJson(route('settings.push.store'), $this->subscription)->assertOk();
    $device = WebPushSubscription::sole();
    $this->withCookie(WebPushSubscription::COOKIE, (string) $device->id)
        ->get(route('settings.push.show'))->assertJsonPath('endpoint', $this->subscription['endpoint']);
    $this->actingAs(User::factory()->create())->postJson(route('settings.push.store'), $this->subscription)->assertConflict();
    $this->actingAs($owner)->post(route('logout'))->assertRedirect();
    $this->assertDatabaseCount('web_push_subscriptions', 0);
});

it('sends a requested preview only to the signed-in browser subscription', function () {
    Queue::fake();
    $user = User::factory()->create();
    $this->actingAs($user)->postJson(route('settings.push.store'), $this->subscription)->assertOk();
    $device = WebPushSubscription::sole();
    $this->postJson(route('settings.push.preview'))->assertNotFound();
    $this->withCookie(WebPushSubscription::COOKIE, (string) $device->id);
    $this->actingAs(User::factory()->create())->withCredentials()->postJson(route('settings.push.preview'))->assertNotFound();
    $this->actingAs($user)->postJson(route('settings.push.preview'))->assertAccepted();
    $job = Queue::pushed(SendWebPushPreview::class)->sole();
    $this->mock(WebPush::class)->shouldReceive('sendOneNotification')->once()
        ->withArgs(fn ($target, $payload) => $target->getEndpoint() === $this->subscription['endpoint']
            && json_decode($payload, true)['title'] === 'FullParty test notification'
            && json_decode($payload, true)['url'] === route('settings', ['locale' => 'en', 'section' => 'notifications'], false))
        ->andReturn(new MessageSentReport(new Request('POST', $this->subscription['endpoint']), new Response(201), true));
    app()->call([$job, 'handle']);
    $device->delete();
    app()->call([$job, 'handle']);
});

it('queues an inbox alert only for subscribed recipients and respects preference changes before delivery', function () {
    Queue::fake();
    $recipient = User::factory()->create(['application_notifications' => true]);
    $this->actingAs($recipient)->postJson(route('settings.push.store'), $this->subscription)->assertOk();
    $service = app(NotificationService::class);
    $event = $service->createEvent('applications.submitted', NotificationCategory::APPLICATIONS, 'notifications.applications.submitted.title');
    $recipients = [$recipient, User::factory()->create(['application_notifications' => true])];
    $service->sendInAppNotifications($event, $recipients);
    $service->sendInAppNotifications($event, $recipients);
    Queue::assertPushed(SendWebPushNotification::class, 1);
    $job = Queue::pushed(SendWebPushNotification::class)->first();
    $this->mock(WebPush::class)->shouldNotReceive('sendOneNotification');
    $recipient->notificationPreferences()->create(['topic' => $event->topic, 'channel' => 'in_app', 'enabled' => false]);
    app()->call([$job, 'handle']);
});

it('delivers critical notices on opted-in devices with system updates muted and retires an expired subscription', function () {
    Queue::fake();
    $recipient = User::factory()->create(['system_notice_notifications' => false]);
    $this->actingAs($recipient)->postJson(route('settings.push.store'), $this->subscription)->assertOk();
    $service = app(NotificationService::class);
    $events = [
        $service->createEvent('system.announcement', NotificationCategory::SYSTEM_NOTICES, 'notifications.system.announcement.title'),
        $service->createEvent('system.maintenance.upcoming', NotificationCategory::SYSTEM_NOTICES, 'notifications.system.maintenance.title', isMandatory: true),
    ];
    $transport = $this->mock(WebPush::class);
    foreach ($events as $event) {
        $broadcast = SystemNotificationBroadcast::create(['notification_event_id' => $event->id]);
        app(WebPushDispatcher::class)->broadcast($broadcast, $recipient->id, $recipient->id);
        if (! $event->is_mandatory) {
            Queue::assertNotPushed(SendWebPushNotification::class);

            continue;
        }
        $job = Queue::pushed(SendWebPushNotification::class)->sole();
        $transport->shouldReceive('sendOneNotification')->once()
            ->withArgs(fn ($device, $payload) => $device->getEndpoint() === $this->subscription['endpoint']
                && json_decode($payload, true)['url'] === route('account.notifications.broadcasts.open', ['locale' => 'en', 'broadcast' => $broadcast->id], false))
            ->andReturn(new MessageSentReport(new Request('POST', $this->subscription['endpoint']), new Response(410), false));
        app()->call([$job, 'handle']);
    }
    $this->assertDatabaseCount('web_push_subscriptions', 0);
});
