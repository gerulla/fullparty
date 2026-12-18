<?php

use App\Models\Activity;
use App\Models\ActivityType;
use App\Models\ApprovedApplicationSite;
use App\Models\CharacterRunVerification;
use App\Models\Group;
use App\Models\GuestAccount;
use App\Models\NotificationEvent;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Notifications\RunNotificationService;
use App\Support\Notifications\NotificationPreferenceChannel;
use App\Support\Notifications\NotificationTopic;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Http::preventStrayRequests();
    $this->group = Group::factory()->create();
    $this->host = $this->group->owner;
    $type = ActivityType::factory()->withPublishedVersion()->create(['is_active' => true]);
    $this->start = now('UTC')->addDays(2)->startOfMinute();
    $this->form = [
        'activity_type_id' => $type->id, 'status' => Activity::STATUS_SCHEDULED, 'is_public' => true,
        'starts_at' => $this->start->format('Y-m-d\TH:i'), 'externally_managed' => true,
        'external_signup_url' => 'https://forms.example.org/signup',
    ];
    $this->createExternal = function (array $changes = []): Activity {
        $this->actingAs($this->host)->post(route('groups.dashboard.activities.store', $this->group), [...$this->form, ...$changes])
            ->assertRedirect()->assertSessionHasNoErrors();

        return $this->group->activities()->oldest('id')->firstOrFail();
    };
});

it('locks the join method and isolates inherited signup URLs, publications and followers across occurrences and copies', function () {
    $create = route('groups.dashboard.activities.store', $this->group);
    $this->actingAs($this->host)->postJson($create, [...$this->form, 'external_signup_url' => ''])->assertJsonValidationErrors('external_signup_url');
    $run = ($this->createExternal)([
        'allow_guest_applications' => true, 'frequency' => 'weekly', 'recurrence' => 'count', 'occurrences' => 2, 'recurrence_timezone' => 'UTC',
    ]);
    $sibling = $this->group->activities()->whereKeyNot($run->id)->sole();
    expect($run->isExternal())->toBeTrue()->and($run->allow_guest_applications)->toBeFalse()
        ->and($run->slots()->exists())->toBeFalse()->and($sibling->external_signup_url)->toBe($this->form['external_signup_url']);
    $edit = route('groups.dashboard.activities.update', [$this->group, $run]);
    $this->putJson($edit, ['externally_managed' => false])->assertJsonValidationErrors('externally_managed');
    $this->putJson($edit, ['external_signup_url' => null])->assertJsonValidationErrors('external_signup_url');
    $newUrl = 'https://forms.example.org/first-week';
    $this->put($edit, ['external_signup_url' => $newUrl])->assertRedirect()->assertSessionHasNoErrors();
    $this->postJson(route('groups.dashboard.activities.external-roster', [$this->group, $run]), ['publish' => true, 'message' => 'Roster in Discord.'])->assertOk();
    $run->followers()->attach(User::factory()->create());
    $this->post(route('groups.dashboard.activities.duplicate', [$this->group, $run]), [
        'title' => 'Another week', 'status' => Activity::STATUS_DRAFT, 'starts_at' => $this->start->copy()->addDays(14)->format('Y-m-d\TH:i'),
        'copy_roster' => true, 'copy_bench' => true, 'copy_fill_ins' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();
    $copy = $this->group->activities()->where('title', 'Another week')->sole();
    expect($copy->external_signup_url)->toBe($newUrl)->and($copy->external_roster_message)->toBeNull()->and($copy->followers()->exists())->toBeFalse()
        ->and($sibling->fresh()->external_signup_url)->toBe($this->form['external_signup_url'])->and($sibling->slots()->exists())->toBeFalse();
});

it('publishes the external roster under run visibility and completes with results and no individual attendance credit', function () {
    Storage::fake('local');
    $run = ($this->createExternal)(['is_public' => false]);
    $params = [$this->group, $run];
    $roster = route('groups.dashboard.activities.external-roster', $params);
    $image = route('groups.activities.external-roster.image', $params);
    $this->postJson($roster, ['publish' => false, 'message' => 'Early edit'])->assertConflict();
    $this->postJson($roster, ['publish' => true, 'message' => '  '])->assertJsonValidationErrors('roster');
    $this->postJson($roster, ['publish' => true, 'message' => 'Check the run thread.'])->assertOk();
    $this->postJson($roster, ['publish' => true, 'message' => 'Second publication'])->assertConflict();
    $this->postJson($roster, ['publish' => false, 'message' => ''])->assertJsonValidationErrors('roster');
    $this->post($roster, ['publish' => 0, 'image' => UploadedFile::fake()->image('roster.png')])->assertOk();
    $stored = $run->fresh()->external_roster_image_path;
    Storage::disk('local')->assertExists($stored);
    $this->get($image)->assertOk()->assertHeader('Content-Type', 'image/png');
    $outsider = User::factory()->create();
    $this->actingAs($outsider)->get($image)->assertNotFound();
    $this->group->users()->attach($outsider, ['role' => 'member', 'joined_at' => now()]);
    $this->get($image)->assertOk();
    $this->postJson(route('groups.activities.application.store', $params), [])->assertNotFound();
    $this->putJson(route('groups.activities.follow', $params))->assertOk();

    $sheet = 'https://docs.google.com/spreadsheets/d/example/edit';
    $this->actingAs($this->host)->postJson($roster, ['publish' => false, 'remove_image' => true, 'url' => $sheet])->assertOk();
    $this->get(route('groups.activities.overview', $params))->assertInertia(fn (Assert $page) => $page
        ->where('activity.external_roster.url', $sheet)->has('activity.approved_signup_rules', 0)
        ->where('activity.approved_roster_rules', fn ($rules) => $rules->contains(fn ($rule) => $rule['label'] === 'Google Sheets' && $rule['path'] === '/spreadsheets')));
    Storage::disk('local')->assertMissing($stored);
    $this->get($image)->assertNotFound();
    $this->post($roster, ['publish' => 0, 'image' => UploadedFile::fake()->image('final-roster.png')])->assertOk();
    $finalImage = $run->fresh()->external_roster_image_path;
    $this->postJson(route('groups.dashboard.activities.complete.attendance', $params))->assertNotFound();
    $this->postJson(route('groups.dashboard.activities.complete', $params), [
        'progress_entry_mode' => 'manual', 'furthest_progress_key' => 'clear',
        'milestones' => [['milestone_key' => 'clear', 'kills' => 1, 'best_progress_percent' => 100]],
        'progress_notes' => 'Cleared on the last pull.',
    ])->assertOk();
    $run->refresh();
    expect($run->status)->toBe(Activity::STATUS_COMPLETE)->and($run->progress_notes)->toBe('Cleared on the last pull.')
        ->and($run->applications()->exists())->toBeFalse()->and($run->slotAssignments()->exists())->toBeFalse()
        ->and(CharacterRunVerification::where('activity_id', $run->id)->exists())->toBeFalse()->and($run->group_follow_up_prepared_at)->toBeNull();
    $this->postJson($roster, ['publish' => false, 'message' => 'Too late'])->assertConflict();
    $this->putJson(route('groups.dashboard.activities.update', $params), ['external_signup_url' => 'https://example.org/late'])->assertForbidden();
    Storage::disk('local')->assertExists($finalImage);
    $this->delete(route('groups.destroy', $this->group))->assertRedirect();
    Storage::disk('local')->assertMissing($finalImage);
});

it('lets only site admins approve a partner link and reflects edits and revocation on existing runs', function () {
    $run = ($this->createExternal)();
    $admin = User::factory()->create(['is_admin' => true]);
    $directory = route('admin.application-sites.index');
    $overview = route('groups.activities.overview', [$this->group, $run]);
    $entry = ['label' => 'Raid signup', 'urls' => ['https://forms.example.org/signup'], 'group_slug' => $this->group->slug];
    $this->get($directory)->assertForbidden();
    $this->postJson(route('admin.application-sites.store'), $entry)->assertForbidden();
    $this->actingAs($admin)->get($directory)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Admin/ApprovedApplicationSites')->where('sites', fn ($sites) => $sites->pluck('urls', 'label')->only(['Discord', 'Google Forms'])->all() === [
            'Discord' => ['discord.com/channels'], 'Google Forms' => ['forms.gle', 'docs.google.com/forms'],
        ]));
    $this->post(route('admin.application-sites.store'), $entry)->assertRedirect()->assertSessionHasNoErrors();
    $site = ApprovedApplicationSite::where('label', $entry['label'])->sole();
    $update = route('admin.application-sites.update', $site);
    Auth::logout();
    $this->get($overview)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('activity.approved_signup_rules.0.label', 'Raid signup')
        ->where('activity.approved_signup_rules.0.path', '/signup'));

    $this->actingAs($admin)->putJson($update, [...$entry, 'urls' => ['*.example.org']])->assertJsonValidationErrors('urls');
    $this->put($update, [...$entry, 'group_slug' => Group::factory()->create()->slug])->assertSessionHasNoErrors();
    $this->get($overview)->assertInertia(fn (Assert $page) => $page->has('activity.approved_signup_rules', 0));
    $this->put($update, [...$entry, 'label' => 'Party signups', 'group_slug' => null])->assertSessionHasNoErrors();
    $this->get($overview)->assertInertia(fn (Assert $page) => $page->where('activity.approved_signup_rules.0.label', 'Party signups'));
    $this->delete(route('admin.application-sites.destroy', $site))->assertRedirect();
    $this->get($overview)->assertInertia(fn (Assert $page) => $page->has('activity.approved_signup_rules', 0));
});

it('keeps following separate from bookmarks, applications and access to notifications', function () {
    $run = ($this->createExternal)();
    $params = [$this->group, $run];
    $follow = route('groups.activities.follow', $params);
    $overview = route('groups.activities.overview', $params);
    $calendar = route('account.runs.index', ['start' => $this->start->toDateString()]);
    Auth::logout();
    $this->get($overview)->assertOk()->assertInertia(fn (Assert $page) => $page->where('activity.external_signup_url', $this->form['external_signup_url']));
    $this->get(route('groups.activities.follow.sign-in', $params))->assertRedirect(route('login'))->assertSessionHas('url.intended', $overview);
    GuestAccount::create(['name' => 'Guest-testing1', 'token_hash' => hash('sha256', 'guest-session')]);
    $this->withSession(['fullparty_guest_session' => 'guest-session'])->putJson($follow)->assertUnauthorized();
    $follower = User::factory()->create();
    $muted = User::factory()->create();
    $banned = User::factory()->create();
    $bookmarkOnly = User::factory()->create();
    $bookmarkOnly->savedActivities()->attach($run);
    $follower->savedActivities()->attach($run);
    foreach ([$follower, $muted, $banned] as $user) {
        $this->actingAs($user)->putJson($follow)->assertOk()->assertJsonPath('following', true);
    }
    $muted->notificationPreferences()->create(['topic' => NotificationTopic::ASSIGNMENTS_ROSTER, 'channel' => NotificationPreferenceChannel::IN_APP, 'enabled' => false]);
    $this->group->bans()->create(['user_id' => $banned->id, 'banned_by_user_id' => $this->host->id]);
    $this->actingAs($follower)->putJson($follow)->assertOk();
    $this->getJson($calendar)->assertOk()->assertJsonCount(1, 'activities')->assertJsonPath('activities.0.is_following', true)->assertJsonPath('activities.0.is_bookmark_only', false);
    $roster = route('groups.dashboard.activities.external-roster', $params);
    $this->actingAs($this->host)->postJson($roster, ['publish' => true, 'message' => 'In the run thread.'])->assertOk();
    $this->postJson($roster, ['publish' => false, 'message' => 'Updated roster.'])->assertOk();
    $notified = UserNotification::whereHas('notificationEvent', fn ($query) => $query->where('type', 'runs.external_roster'))->pluck('user_id');
    expect($notified->all())->toBe([$follower->id, $follower->id]);
    $run->update(['joining_instructions' => [
        'discord_required' => true, 'invite_url' => 'https://discord.gg/example', 'voice' => 'listen',
        'channel' => 'Private channel', 'gather_minutes' => 15, 'extra_steps' => 'Private instructions',
    ]]);
    app(RunNotificationService::class)->dispatchDueReminders($this->start->toImmutable()->subMinute());
    $reminder = NotificationEvent::where('type', 'runs.starting_soon')->sole();
    expect($reminder->payload['joining_instructions'])->toEqual(['discord_required' => true, 'voice' => 'listen', 'gather_minutes' => 15])
        ->and(UserNotification::where('notification_event_id', $reminder->id)->where('user_id', $follower->id)->exists())->toBeTrue();
    $this->actingAs($follower)->deleteJson($follow)->assertOk()->assertJsonPath('following', false);
    $this->getJson($calendar)->assertOk()->assertJsonCount(1, 'activities')->assertJsonPath('activities.0.is_following', false)->assertJsonPath('activities.0.is_bookmark_only', true);
    expect($run->applications()->exists())->toBeFalse();
});
