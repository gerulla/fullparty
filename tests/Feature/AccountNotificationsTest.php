<?php

use App\Events\UserNotificationsUpdated;
use App\Models\NotificationEvent;
use App\Models\SystemNotificationBroadcast;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('shows the notifications history page with the first 50 newest notifications and pagination metadata', function () {
    $user = User::factory()->create();

    $createdNotifications = collect();

    foreach (range(1, 55) as $index) {
        $createdNotifications->push(createNotificationForUser(
            $user,
            createdAt: now()->subMinutes(55 - $index),
        ));
    }

    $newestNotification = $createdNotifications->last();
    $oldestOnFirstPage = $createdNotifications->slice(5)->first();

    $this->actingAs($user);

    $this->get(route('account.notifications.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard/Account/Notifications')
            ->where('unreadCount', 55)
            ->has('notificationsPage.items', 50)
            ->where('notificationsPage.items.0.id', "user:{$newestNotification->id}")
            ->where('notificationsPage.items.49.id', "user:{$oldestOnFirstPage->id}")
            ->where('notificationsPage.pagination.current_page', 1)
            ->where('notificationsPage.pagination.next_page', 2)
            ->where('notificationsPage.pagination.has_more_pages', true)
            ->where('notificationsPage.pagination.total', 55)
        );
});

it('returns later notification pages through the feed endpoint', function () {
    $user = User::factory()->create();

    $createdNotifications = collect();

    foreach (range(1, 55) as $index) {
        $createdNotifications->push(createNotificationForUser(
            $user,
            createdAt: now()->subMinutes(55 - $index),
        ));
    }

    $expectedSecondPage = $createdNotifications->take(5)->reverse()->values();

    $this->actingAs($user);

    $response = $this->getJson(route('account.notifications.feed', [
        'page' => 2,
    ]));

    $response
        ->assertOk()
        ->assertJsonCount(5, 'items')
        ->assertJsonPath('items.0.id', "user:{$expectedSecondPage[0]->id}")
        ->assertJsonPath('items.4.id', "user:{$expectedSecondPage[4]->id}")
        ->assertJsonPath('pagination.current_page', 2)
        ->assertJsonPath('pagination.next_page', null)
        ->assertJsonPath('pagination.has_more_pages', false)
        ->assertJsonPath('pagination.total', 55);
});

it('searches localized history across personal and visible broadcast notifications before paginating', function () {
    $user = User::factory()->create(['system_notice_notifications' => false]);
    $other = User::factory()->create();
    $read = createNotificationForUser($user, readAt: now());
    $unread = createNotificationForUser($user);
    $foreign = createNotificationForUser($other, readAt: now());
    foreach ([$read, $unread, $foreign] as $entry) {
        $entry->notificationEvent->forceFill([
            'category' => 'runs_and_reminders',
            'title_key' => 'notifications.runs.completed.title',
            'body_key' => 'notifications.runs.completed.body',
            'message_params' => ['activity' => 'Eorzea 50%'],
        ])->save();
    }

    $this->actingAs($user);
    $filters = ['locale' => 'de', 'q' => 'ABGESCHLOSSEN 50%', 'category' => 'runs_and_reminders', 'status' => 'read'];
    $this->get(route('account.notifications.index', $filters))
        ->assertInertia(fn (Assert $page) => $page->where('notificationsPage.pagination.total', 1)
            ->where('notificationsPage.items.0.id', "user:{$read->id}")
            ->where('unreadCount', 1));
    $this->getJson(route('account.notifications.feed', [...$filters, 'status' => 'unread']))
        ->assertJsonPath('pagination.total', 1)->assertJsonPath('items.0.id', "user:{$unread->id}");

    $visible = createSystemBroadcast();
    createSystemBroadcast(isMandatory: false);
    $broadcastFilters = ['q' => 'Heads up', 'category' => 'system_notices', 'status' => 'unread'];
    $this->getJson(route('account.notifications.feed', $broadcastFilters))
        ->assertJsonPath('pagination.total', 1)->assertJsonPath('items.0.id', "broadcast:{$visible->id}");
    $this->get(route('account.notifications.broadcasts.open', $visible));
    $this->getJson(route('account.notifications.feed', $broadcastFilters))->assertJsonPath('pagination.total', 0);
    $this->getJson(route('account.notifications.feed', ['q' => '_']))->assertJsonPath('pagination.total', 0);
});

it('returns the unread count and latest notifications for the bell summary endpoint', function () {
    $user = User::factory()->create();

    $latestNotifications = collect();

    foreach (range(1, 6) as $index) {
        $latestNotifications->push(createNotificationForUser(
            $user,
            createdAt: now()->subMinutes(6 - $index),
        ));
    }

    createNotificationForUser(
        $user,
        readAt: now(),
        createdAt: now()->subMinutes(10),
    );

    $expectedLatest = $latestNotifications->reverse()->take(5)->values();

    $this->actingAs($user);

    $this->getJson(route('account.notifications.summary'))
        ->assertOk()
        ->assertJsonPath('unread_count', 6)
        ->assertJsonCount(5, 'latest')
        ->assertJsonPath('latest.0.id', "user:{$expectedLatest[0]->id}")
        ->assertJsonPath('latest.4.id', "user:{$expectedLatest[4]->id}")
        ->assertJsonPath('latest.0.created_at', $expectedLatest[0]->created_at?->toIso8601String())
        ->assertJsonPath('latest.0.is_unread', true);
});

it('shares unread counts and latest notifications in inertia props for authenticated users', function () {
    $user = User::factory()->create();

    $unreadNotifications = collect();

    foreach (range(1, 6) as $index) {
        $unreadNotifications->push(createNotificationForUser(
            $user,
            createdAt: now()->subMinutes(6 - $index),
        ));
    }

    createNotificationForUser(
        $user,
        readAt: now(),
        createdAt: now()->subMinutes(10),
    );

    $latestUnread = $unreadNotifications->last();

    $this->actingAs($user);

    $this->get(route('settings'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('notifications.unread_count', 6)
            ->has('notifications.latest', 5)
            ->where('notifications.latest.0.id', "user:{$latestUnread->id}")
            ->where('notifications.latest.0.created_at', $latestUnread->created_at?->toIso8601String())
            ->where('notifications.latest.0.is_unread', true)
        );
});

it('includes visible system notification broadcasts in the inbox without creating user notification rows', function () {
    $user = User::factory()->create([
        'system_notice_notifications' => true,
    ]);

    $broadcast = createSystemBroadcast(
        type: 'system.announcement',
        isMandatory: false,
        createdAt: now(),
    );

    $this->actingAs($user);

    $this->getJson(route('account.notifications.summary'))
        ->assertOk()
        ->assertJsonPath('unread_count', 1)
        ->assertJsonPath('latest.0.id', "broadcast:{$broadcast->id}")
        ->assertJsonPath('latest.0.created_at', $broadcast->created_at?->toIso8601String())
        ->assertJsonPath('latest.0.is_unread', true);

    expect($user->fresh()->inAppNotifications)->toHaveCount(0);
});

it('marks all of the users notifications as read', function () {
    Event::fake([UserNotificationsUpdated::class]);

    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $first = createNotificationForUser($user);
    $second = createNotificationForUser($user);
    $otherUsersNotification = createNotificationForUser($otherUser);

    $this->actingAs($user);

    $this->post(route('account.notifications.read-all'))
        ->assertRedirect();

    expect($first->fresh()->read_at)->not->toBeNull()
        ->and($second->fresh()->read_at)->not->toBeNull()
        ->and($otherUsersNotification->fresh()->read_at)->toBeNull();

    Event::assertDispatchedTimes(UserNotificationsUpdated::class, 1);
    Event::assertDispatched(UserNotificationsUpdated::class, function (UserNotificationsUpdated $event) use ($user) {
        return $event->userId === $user->id;
    });
});

it('marks a single inbox item as read in place for the current viewer', function () {
    Event::fake([UserNotificationsUpdated::class]);
    $user = User::factory()->create(['system_notice_notifications' => false]);
    $other = User::factory()->create();
    $personal = createNotificationForUser($user);
    $foreign = createNotificationForUser($other);
    $broadcast = createSystemBroadcast();
    $hidden = createSystemBroadcast(isMandatory: false);
    $history = route('account.notifications.index', ['status' => 'unread']);

    $this->actingAs($user)->from($history);
    $items = collect($this->getJson(route('account.notifications.feed'))->json('items'))->keyBy('id');
    $this->post($items["user:{$personal->id}"]['read_url'])->assertRedirect($history);
    $this->getJson(route('account.notifications.summary'))->assertJsonPath('unread_count', 1);
    $this->post($items["broadcast:{$broadcast->id}"]['read_url'])->assertRedirect($history);
    $this->getJson(route('account.notifications.feed', ['status' => 'unread']))->assertJsonCount(0, 'items');
    $this->post(route('account.notifications.read', $foreign))->assertNotFound();
    $this->post(route('account.notifications.broadcasts.read', $hidden))->assertNotFound();
    expect($foreign->fresh()->read_at)->toBeNull();
    expect($broadcast->reads()->where('user_id', $other->id)->exists())->toBeFalse();
    Event::assertDispatchedTimes(UserNotificationsUpdated::class, 2);
});

it('marks visible broadcast notifications as read when marking all notifications as read', function () {
    Event::fake([UserNotificationsUpdated::class]);

    $user = User::factory()->create([
        'system_notice_notifications' => true,
    ]);

    $broadcast = createSystemBroadcast();

    $this->actingAs($user)
        ->post(route('account.notifications.read-all'))
        ->assertRedirect();

    $this->getJson(route('account.notifications.summary'))
        ->assertOk()
        ->assertJsonPath('unread_count', 0);

    expect($broadcast->reads()->where('user_id', $user->id)->exists())->toBeTrue();

    Event::assertDispatchedTimes(UserNotificationsUpdated::class, 1);
});

it('opens a notification, marks it as read, and redirects to its action url', function () {
    Event::fake([UserNotificationsUpdated::class]);

    $user = User::factory()->create();
    $notification = createNotificationForUser(
        $user,
        actionUrl: '/settings',
    );

    $this->actingAs($user);

    $this->get(route('account.notifications.open', $notification))
        ->assertRedirect('/en/settings');

    expect($notification->fresh()->read_at)->not->toBeNull();

    Event::assertDispatchedTimes(UserNotificationsUpdated::class, 1);
    Event::assertDispatched(UserNotificationsUpdated::class, function (UserNotificationsUpdated $event) use ($user) {
        return $event->userId === $user->id;
    });
});

it('opens notification action urls using the current locale', function () {
    Event::fake([UserNotificationsUpdated::class]);

    $user = User::factory()->create();
    $notification = createNotificationForUser(
        $user,
        actionUrl: '/en/settings?tab=notifications#channels',
    );

    $this->actingAs($user);

    $this->get(route('account.notifications.open', [
        'locale' => 'de',
        'notification' => $notification,
    ]))->assertRedirect('/de/settings?tab=notifications#channels');

    expect($notification->fresh()->read_at)->not->toBeNull();
});

it('opens same-origin absolute notification action urls using the current locale', function () {
    Event::fake([UserNotificationsUpdated::class]);

    $user = User::factory()->create();
    $notification = createNotificationForUser(
        $user,
        actionUrl: 'http://fullparty.test/en/account/applications',
    );

    $this->actingAs($user);

    $this->get(route('account.notifications.open', [
        'locale' => 'ja',
        'notification' => $notification,
    ]))->assertRedirect('/ja/account/applications');

    expect($notification->fresh()->read_at)->not->toBeNull();
});

it('redirects notification opens without an action url back to the notifications page', function () {
    Event::fake([UserNotificationsUpdated::class]);

    $user = User::factory()->create();
    $notification = createNotificationForUser(
        $user,
        actionUrl: null,
    );

    $this->actingAs($user);

    $this->get(route('account.notifications.open', $notification))
        ->assertRedirect(route('account.notifications.index'));

    expect($notification->fresh()->read_at)->not->toBeNull();

    Event::assertDispatchedTimes(UserNotificationsUpdated::class, 1);
    Event::assertDispatched(UserNotificationsUpdated::class, function (UserNotificationsUpdated $event) use ($user) {
        return $event->userId === $user->id;
    });
});

it('does not redirect notification opens to external action urls', function () {
    Event::fake([UserNotificationsUpdated::class]);

    $user = User::factory()->create();
    $notification = createNotificationForUser(
        $user,
        actionUrl: 'https://attacker.example/phish',
    );

    $this->actingAs($user);

    $this->get(route('account.notifications.open', $notification))
        ->assertRedirect(route('account.notifications.index'));

    expect($notification->fresh()->read_at)->not->toBeNull();

    Event::assertDispatchedTimes(UserNotificationsUpdated::class, 1);
});

it('opens a broadcast notification, marks it as read, and redirects to its action url', function () {
    Event::fake([UserNotificationsUpdated::class]);

    $user = User::factory()->create([
        'system_notice_notifications' => true,
    ]);

    $broadcast = createSystemBroadcast(
        actionUrl: '/settings',
    );

    $this->actingAs($user)
        ->get(route('account.notifications.broadcasts.open', $broadcast))
        ->assertRedirect('/en/settings');

    expect($broadcast->reads()->where('user_id', $user->id)->exists())->toBeTrue();

    Event::assertDispatchedTimes(UserNotificationsUpdated::class, 1);
});

it('opens broadcast action urls using the current locale', function () {
    Event::fake([UserNotificationsUpdated::class]);

    $user = User::factory()->create([
        'system_notice_notifications' => true,
    ]);

    $broadcast = createSystemBroadcast(
        actionUrl: '/en/settings',
    );

    $this->actingAs($user)
        ->get(route('account.notifications.broadcasts.open', [
            'locale' => 'fr',
            'broadcast' => $broadcast,
        ]))
        ->assertRedirect('/fr/settings');

    expect($broadcast->reads()->where('user_id', $user->id)->exists())->toBeTrue();
});

it('does not allow users to open another users notification', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $notification = createNotificationForUser($otherUser);

    $this->actingAs($user);

    $this->get(route('account.notifications.open', $notification))
        ->assertNotFound();
});

function createNotificationForUser(
    User $user,
    ?string $actionUrl = '/settings',
    ?Carbon $readAt = null,
    ?Carbon $createdAt = null,
): UserNotification {
    $timestamp = $createdAt ?? now();

    $event = NotificationEvent::query()->forceCreate([
        'type' => 'user.settings.notifications_updated',
        'category' => 'account_character_updates',
        'title_key' => 'notifications.user.settings.notifications_updated.title',
        'body_key' => 'notifications.user.settings.notifications_updated.body',
        'message_params' => [
            'changed_setting_label_keys' => [
                'settings.notifications.applications',
            ],
        ],
        'action_url' => $actionUrl,
    ]);

    $event->forceFill([
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ])->saveQuietly();

    $notification = UserNotification::query()->forceCreate([
        'notification_event_id' => $event->id,
        'user_id' => $user->id,
        'read_at' => $readAt,
    ]);

    $notification->forceFill([
        'read_at' => $readAt,
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ])->saveQuietly();

    return $notification;
}

function createSystemBroadcast(
    string $type = 'system.maintenance.upcoming',
    bool $isMandatory = true,
    ?string $actionUrl = '/settings',
    ?Carbon $createdAt = null,
): SystemNotificationBroadcast {
    $timestamp = $createdAt ?? now();

    $event = NotificationEvent::query()->forceCreate([
        'type' => $type,
        'category' => 'system_notices',
        'is_mandatory' => $isMandatory,
        'title_key' => $type === 'system.announcement'
            ? 'notifications.system.announcement.title'
            : 'notifications.system.maintenance.title',
        'body_key' => $type === 'system.announcement'
            ? 'notifications.system.announcement.body'
            : 'notifications.system.maintenance.body',
        'message_params' => [
            'headline' => 'Heads up',
            'message' => 'Something site-wide happened.',
        ],
        'action_url' => $actionUrl,
    ]);

    $event->forceFill([
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ])->saveQuietly();

    $broadcast = SystemNotificationBroadcast::query()->create([
        'notification_event_id' => $event->id,
    ]);

    $broadcast->forceFill([
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ])->saveQuietly();

    return $broadcast;
}
