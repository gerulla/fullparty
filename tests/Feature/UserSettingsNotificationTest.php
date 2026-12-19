<?php

use App\Models\AuditLog;
use App\Models\NotificationEvent;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\UserNotificationPreference;
use App\Support\Notifications\NotificationCategory;
use App\Support\Notifications\NotificationPreferenceChannel;
use App\Support\Notifications\NotificationTopic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('creates an in app notification when the username is updated', function () {
    $user = User::factory()->create([
        'name' => 'Before Name',
    ]);

    $this->actingAs($user);

    $this->post(route('settings.username'), [
        'username' => "  A\u{200B}fter   Name  ",
    ])->assertRedirect(route('settings'));

    $user->refresh();

    expect($user->name)->toBe('After Name');

    $auditLog = AuditLog::query()->where('action', 'user.settings.username_updated')->sole();

    expect($auditLog->actor_user_id)->toBe($user->id)
        ->and($auditLog->metadata['changes']['name']['old'])->toBe('Before Name')
        ->and($auditLog->metadata['changes']['name']['new'])->toBe('After Name');

    $event = NotificationEvent::query()->where('type', 'user.settings.username_updated')->sole();

    expect($event->category)->toBe(NotificationCategory::ACCOUNT_CHARACTER_UPDATES)
        ->and($event->is_mandatory)->toBeFalse()
        ->and($event->actor_user_id)->toBe($user->id)
        ->and($event->subject_type)->toBe(User::class)
        ->and($event->subject_id)->toBe($user->id)
        ->and($event->title_key)->toBe('notifications.user.settings.username_updated.title')
        ->and($event->body_key)->toBe('notifications.user.settings.username_updated.body')
        ->and($event->action_url)->toBe(route('settings'))
        ->and($event->message_params['changed_setting_label_keys'])->toBe([
            'general.username',
        ]);

    $userNotification = UserNotification::query()->where('notification_event_id', $event->id)->sole();

    expect($userNotification->user_id)->toBe($user->id);
});

it('does not create an in app settings notification when account settings notifications are disabled', function () {
    $user = User::factory()->create([
        'name' => 'Before Name',
        'account_character_notifications' => true,
    ]);

    UserNotificationPreference::query()->create([
        'user_id' => $user->id,
        'topic' => NotificationTopic::ACCOUNT_SETTINGS,
        'channel' => NotificationPreferenceChannel::IN_APP,
        'enabled' => false,
    ]);

    $this->actingAs($user);

    $this->post(route('settings.username'), [
        'username' => 'After Name',
    ])->assertRedirect(route('settings'));

    $event = NotificationEvent::query()->where('type', 'user.settings.username_updated')->sole();

    expect($event->is_mandatory)->toBeFalse()
        ->and(UserNotification::query()->where('notification_event_id', $event->id)->exists())->toBeFalse();
});

it('updates the user profile picture without touching character avatars', function () {
    Storage::fake('public');

    $user = User::factory()->create([
        'avatar_url' => null,
    ]);
    $character = $user->characters()->create([
        'name' => 'Dena Marvin',
        'world' => 'Twintania',
        'datacenter' => 'Light',
        'lodestone_id' => '123456',
        'avatar_url' => 'https://example.com/character-avatar.png',
        'verified_at' => now(),
    ]);

    $this->actingAs($user);

    $this->from(route('settings'))->post(route('settings.profile-picture'), [
        'profile_picture' => UploadedFile::fake()->image('avatar.png')->size(5121),
    ])->assertRedirect(route('settings'))
        ->assertSessionHasErrors('profile_picture');

    expect($user->fresh()->avatar_url)->toBeNull()
        ->and(NotificationEvent::query()->where('type', 'user.settings.profile_picture_updated')->exists())->toBeFalse();

    $this->post(route('settings.profile-picture'), [
        'profile_picture' => UploadedFile::fake()->image('avatar.png', 400, 300),
    ])->assertRedirect(route('settings'))
        ->assertSessionHas('success', ['profile_picture_updated']);

    $user->refresh();
    $character->refresh();

    expect($user->avatar_url)->not->toBeNull()
        ->and($user->avatar_url)->toContain('/storage/users/')
        ->and($character->avatar_url)->toBe('https://example.com/character-avatar.png');

    $storedPath = str_replace('storage/', '', ltrim((string) parse_url($user->avatar_url, PHP_URL_PATH), '/'));
    Storage::disk('public')->assertExists($storedPath);

    $auditLog = AuditLog::query()->where('action', 'user.settings.profile_picture_updated')->sole();

    expect($auditLog->actor_user_id)->toBe($user->id)
        ->and($auditLog->metadata['changes']['avatar_url']['old'])->toBeNull()
        ->and($auditLog->metadata['changes']['avatar_url']['new'])->toBe($user->avatar_url);

    $event = NotificationEvent::query()->where('type', 'user.settings.profile_picture_updated')->sole();

    expect($event->category)->toBe(NotificationCategory::ACCOUNT_CHARACTER_UPDATES)
        ->and($event->is_mandatory)->toBeFalse()
        ->and($event->message_params['changed_setting_label_keys'])->toBe([
            'general.profile_picture',
        ]);

    $userNotification = UserNotification::query()->where('notification_event_id', $event->id)->sole();

    expect($userNotification->user_id)->toBe($user->id);
});

it('updates the password and creates an in app notification when the current password is valid', function () {
    $user = User::factory()->create([
        'password' => Hash::make('OldPassword123!'),
    ]);

    DB::table('sessions')->insert([
        [
            'id' => 'other-session',
            'user_id' => $user->id,
            'ip_address' => '127.0.0.2',
            'user_agent' => 'Other browser',
            'payload' => 'payload',
            'last_activity' => now()->subMinute()->timestamp,
        ],
    ]);

    $this->actingAs($user);

    $this->from(route('settings'))->post(route('settings.password'), [
        'current_password' => 'DefinitelyWrong123!',
        'password' => 'NewPassword123!',
        'password_confirmation' => 'NewPassword123!',
    ])->assertRedirect(route('settings'))
        ->assertSessionHasErrors('current_password');

    $user->refresh();

    expect(Hash::check('OldPassword123!', $user->password))->toBeTrue()
        ->and(Hash::check('NewPassword123!', $user->password))->toBeFalse()
        ->and(AuditLog::query()->where('action', 'user.settings.password_updated')->exists())->toBeFalse()
        ->and(NotificationEvent::query()->where('type', 'user.settings.password_updated')->exists())->toBeFalse();

    $this->post(route('settings.password'), [
        'current_password' => 'OldPassword123!',
        'password' => 'NewPassword123!',
        'password_confirmation' => 'NewPassword123!',
    ])->assertRedirect(route('settings'));

    $user->refresh();

    expect(Hash::check('NewPassword123!', $user->password))->toBeTrue()
        ->and(Hash::check('OldPassword123!', $user->password))->toBeFalse();
    expect(DB::table('sessions')->where('id', 'other-session')->exists())->toBeFalse();

    $auditLog = AuditLog::query()->where('action', 'user.settings.password_updated')->sole();

    expect($auditLog->actor_user_id)->toBe($user->id)
        ->and($auditLog->metadata['changed_fields'])->toBe(['password']);

    $event = NotificationEvent::query()->where('type', 'user.settings.password_updated')->sole();

    expect($event->category)->toBe(NotificationCategory::ACCOUNT_CHARACTER_UPDATES)
        ->and($event->is_mandatory)->toBeFalse()
        ->and($event->actor_user_id)->toBe($user->id)
        ->and($event->subject_type)->toBe(User::class)
        ->and($event->subject_id)->toBe($user->id)
        ->and($event->title_key)->toBe('notifications.user.settings.password_updated.title')
        ->and($event->body_key)->toBe('notifications.user.settings.password_updated.body')
        ->and($event->action_url)->toBe(route('settings'))
        ->and($event->message_params['changed_setting_label_keys'])->toBe([
            'settings.account.password',
        ]);

    $userNotification = UserNotification::query()->where('notification_event_id', $event->id)->sole();

    expect($userNotification->user_id)->toBe($user->id);
});

it('allows a social-only user without an existing password to set one from settings', function () {
    $user = User::factory()->create([
        'password' => null,
    ]);

    $this->actingAs($user);

    $this->post(route('settings.password'), [
        'current_password' => '',
        'password' => 'BrandNew123!',
        'password_confirmation' => 'BrandNew123!',
    ])->assertRedirect(route('settings'));

    $user->refresh();

    expect($user->password)->not->toBeNull()
        ->and(Hash::check('BrandNew123!', $user->password))->toBeTrue();
});
