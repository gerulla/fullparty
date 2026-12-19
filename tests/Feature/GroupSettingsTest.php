<?php

use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\User;
use App\Services\Groups\GroupAvailabilityScheduleService;
use App\Support\Input\TextInputSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('sanitizes edits and preserves omitted discovery settings', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->create([
        'owner_id' => $owner->id,
        'group_type' => Group::TYPE_COMMUNITY,
        'primary_focuses' => ['progression'],
        'active_timezone' => 'Europe/London',
        'active_days' => ['fri'],
        'active_start_time' => '19:00',
        'active_end_time' => '22:00',
    ]);
    $sanitizer = app(TextInputSanitizer::class);

    $rawName = "Gru\u{0308}ppe\u{00A0}\u{200B}Test";
    $rawDescription = "First\u{00A0}line\u{200B}\r\nSecond\u{202E} line\t";

    $this->actingAs($owner)
        ->put(route('groups.dashboard.settings.update', $group), [
            'name' => $rawName,
            'description' => $rawDescription,
            'discord_invite_url' => $group->discord_invite_url,
            'datacenter' => $group->datacenter,
            'join_mode' => $group->join_mode,
            'is_visible' => $group->is_visible,
        ])
        ->assertRedirect();

    $group->refresh();

    expect($group->name)->toBe($sanitizer->sanitizeSingleLine($rawName))
        ->and($group->primary_focuses)->toBe(['progression'])
        ->and($group->active_timezone)->toBe('Europe/London')
        ->and($group->active_days)->toBe(['fri'])
        ->and($group->active_start_time)->toBe('19:00')
        ->and($group->active_end_time)->toBe('22:00')
        ->and($group->description)->toBe($sanitizer->sanitizeMultiline($rawDescription));
});

it('updates group profile and banner images from general settings', function () {
    Storage::fake('public');

    $owner = User::factory()->create();
    $group = Group::factory()->create([
        'owner_id' => $owner->id,
        'group_type' => Group::TYPE_COMMUNITY,
    ]);

    $this->actingAs($owner)
        ->put(route('groups.dashboard.settings.update', $group), [
            'name' => $group->name,
            'description' => $group->description,
            'discord_invite_url' => $group->discord_invite_url,
            'datacenter' => $group->datacenter,
            'join_mode' => $group->join_mode,
            'is_visible' => $group->is_visible,
            'profile_picture' => UploadedFile::fake()->image('profile.png', 256, 256),
            'banner_image' => UploadedFile::fake()->image('banner.png', 1500, 500),
        ])
        ->assertRedirect();

    $group->refresh();

    expect($group->profile_picture_url)->toContain('/storage/groups/')
        ->and($group->banner_image_url)->toContain('/storage/groups/');

    $profilePath = ltrim((string) parse_url($group->profile_picture_url, PHP_URL_PATH), '/');
    $bannerPath = ltrim((string) parse_url($group->banner_image_url, PHP_URL_PATH), '/');
    $storedProfilePath = str_replace('storage/', '', $profilePath);
    $storedBannerPath = str_replace('storage/', '', $bannerPath);

    expect($profilePath)->toEndWith('.webp')
        ->and($bannerPath)->toEndWith('.webp');

    Storage::disk('public')->assertExists($storedProfilePath);
    Storage::disk('public')->assertExists($storedBannerPath);

    $profileImageInfo = getimagesizefromstring(Storage::disk('public')->get($storedProfilePath));
    $bannerImageInfo = getimagesizefromstring(Storage::disk('public')->get($storedBannerPath));

    expect($profileImageInfo['mime'] ?? null)->toBe('image/webp')
        ->and($bannerImageInfo['mime'] ?? null)->toBe('image/webp');
});

it('allows admins to update group settings and feature flags but forbids moderators', function () {
    Storage::fake('local');
    $owner = User::factory()->create();
    $admin = User::factory()->create();
    $moderator = User::factory()->create();
    $group = Group::factory()->create([
        'owner_id' => $owner->id,
        'group_type' => Group::TYPE_COMMUNITY,
        'name' => 'Original Group',
    ]);

    $group->memberships()->create([
        'user_id' => $admin->id,
        'role' => GroupMembership::ROLE_ADMIN,
        'joined_at' => now(),
    ]);
    $group->memberships()->create([
        'user_id' => $moderator->id,
        'role' => GroupMembership::ROLE_MODERATOR,
        'joined_at' => now(),
    ]);

    $this->actingAs($admin)
        ->get(route('groups.dashboard.settings', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('group.permissions.can_manage_group', false)
            ->where('group.permissions.can_update_group_settings', true)
            ->where('group.permissions.can_manage_discovery', true)
            ->has('group.quick_create_shortcuts', 3)
        );

    $this->actingAs($admin)
        ->put(route('groups.dashboard.settings.update', $group), [
            'name' => 'Admin Updated Group',
            'features' => [
                'availability_scheduler_enabled' => true,
                'statistics_enabled' => false,
                'leaderboard_enabled' => true,
                'calendar_sync_enabled' => true,
                'resource_hub_enabled' => true,
            ],
            'description' => $group->description,
            'discord_invite_url' => $group->discord_invite_url,
            'datacenter' => $group->datacenter,
            'join_mode' => $group->join_mode,
            'is_visible' => $group->is_visible,
        ])
        ->assertRedirect();

    $group->refresh();
    expect($group->name)->toBe('Admin Updated Group')
        ->and($group->features->availability_scheduler_enabled)->toBeTrue()
        ->and($group->features->statistics_enabled)->toBeFalse()
        ->and($group->features->calendar_sync_enabled)->toBeTrue()
        ->and($group->features->resource_hub_enabled)->toBeTrue();

    $this->actingAs($moderator)
        ->get(route('groups.dashboard.settings', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('group.permissions.can_manage_group', false)
            ->where('group.permissions.can_update_group_settings', false)
            ->where('group.permissions.can_manage_discovery', false)
            ->where('group.quick_create_shortcuts', [])
        );

    $this->actingAs($moderator)
        ->put(route('groups.dashboard.settings.update', $group), [
            'name' => 'Moderator Updated Group',
            'description' => $group->description,
            'discord_invite_url' => $group->discord_invite_url,
            'datacenter' => $group->datacenter,
            'join_mode' => $group->join_mode,
            'is_visible' => $group->is_visible,
        ])
        ->assertForbidden();

    expect($group->fresh()->name)->toBe('Admin Updated Group');
});

it('persists availability settings and member schedules', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $group = Group::factory()->create([
        'owner_id' => $owner->id,
        'group_type' => Group::TYPE_COMMUNITY,
    ]);
    $this->actingAs($owner)->get(route('groups.dashboard.availability', $group))->assertNotFound();
    $group->features()->update(['availability_scheduler_enabled' => true]);
    $group->memberships()->create([
        'user_id' => $member->id,
        'role' => GroupMembership::ROLE_MEMBER,
        'joined_at' => now(),
    ]);

    $this->actingAs($member)
        ->put(route('groups.dashboard.availability.schedule.update', $group), [
            'cycle_weeks' => 2,
            'repeats' => true,
            'lock_weekends' => false,
            'on_hiatus' => false,
            'starts_on' => now()->startOfWeek()->toDateString(),
            'timezone' => 'Europe/London',
            'windows' => [
                [
                    'cycle_week' => 0,
                    'weekday' => 1,
                    'status' => 'available',
                    'starts_at' => '18:00',
                    'ends_at' => '22:00',
                ],
                [
                    'cycle_week' => 1,
                    'weekday' => 5,
                    'status' => 'tentative',
                    'starts_at' => '22:00',
                    'ends_at' => '03:00',
                ],
            ],
            'exceptions' => [
                [
                    'date' => now()->addWeek()->toDateString(),
                    'starts_at' => '19:00',
                    'ends_at' => '21:00',
                ],
            ],
        ])
        ->assertRedirect();

    $scheduleId = DB::table('group_availability_schedules')
        ->where('group_id', $group->id)
        ->where('user_id', $member->id)
        ->value('id');

    expect($scheduleId)->not->toBeNull();

    $this->assertDatabaseHas('group_availability_schedules', [
        'id' => $scheduleId,
        'cycle_weeks' => 2,
        'repeats' => true,
        'lock_weekends' => false,
        'on_hiatus' => false,
        'timezone' => 'Europe/London',
    ]);
    $this->assertDatabaseHas('group_availability_windows', [
        'schedule_id' => $scheduleId,
        'cycle_week' => 1,
        'weekday' => 5,
        'status' => 'tentative',
        'starts_minute' => 1320,
        'ends_minute' => 1620,
    ]);
    $this->assertDatabaseHas('group_availability_exceptions', [
        'schedule_id' => $scheduleId,
        'starts_minute' => 1140,
        'ends_minute' => 1260,
    ]);

    $this->actingAs($member)
        ->get(route('groups.dashboard.availability', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('schedule.cycle_weeks', 2)
            ->where('schedule.timezone', 'Europe/London')
            ->has('schedule.windows', 2)
            ->where('schedule.windows.1.ends_at', '03:00')
            ->has('schedule.exceptions', 1)
        );

    $this->actingAs($owner)
        ->put(route('groups.dashboard.availability.settings.update', $group), [
            'minimum_role' => 'moderator',
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('group_availability_settings', [
        'group_id' => $group->id,
        'minimum_role' => 'moderator',
    ]);

    $this->actingAs($member)
        ->put(route('groups.dashboard.availability.schedule.update', $group), [
            'cycle_weeks' => 1,
            'repeats' => true,
            'lock_weekends' => true,
            'on_hiatus' => false,
            'starts_on' => now()->toDateString(),
            'timezone' => 'UTC',
            'windows' => [],
            'exceptions' => [],
        ])
        ->assertForbidden();
});

it('restricts moderator availability pages and summaries to moderators and above', function () {
    $this->travelTo(now()->setDate(2026, 7, 13)->setTime(16, 15));

    $owner = User::factory()->create();
    $moderator = User::factory()->create();
    $member = User::factory()->create();
    $group = Group::factory()->create([
        'owner_id' => $owner->id,
        'group_type' => Group::TYPE_STATIC,
    ]);
    $group->features()->update(['availability_scheduler_enabled' => true]);
    $group->memberships()->createMany([
        [
            'user_id' => $moderator->id,
            'role' => GroupMembership::ROLE_MODERATOR,
            'joined_at' => now(),
        ],
        [
            'user_id' => $member->id,
            'role' => GroupMembership::ROLE_MEMBER,
            'joined_at' => now(),
        ],
    ]);
    $group->availabilitySettings()->create(['minimum_role' => 'moderator']);

    foreach ([$owner, $moderator, $member] as $user) {
        app(GroupAvailabilityScheduleService::class)->save($group, $user, [
            'cycle_weeks' => 1,
            'repeats' => true,
            'lock_weekends' => false,
            'on_hiatus' => false,
            'starts_on' => now()->startOfWeek()->toDateString(),
            'timezone' => config('app.timezone'),
            'windows' => [[
                'cycle_week' => 0,
                'weekday' => now()->isoWeekday(),
                'status' => 'available',
                'starts_at' => '16:00',
                'ends_at' => '20:00',
            ]],
            'exceptions' => [],
        ]);
    }

    $selectionRoute = route('groups.dashboard.availability.selection', [
        'group' => $group,
        'starts_at' => now()->startOfHour()->toIso8601String(),
        'ends_at' => now()->startOfHour()->addHours(2)->toIso8601String(),
    ]);

    $this->actingAs($member)
        ->get(route('groups.dashboard.availability', $group))
        ->assertForbidden();
    $this->actingAs($member)
        ->getJson($selectionRoute)
        ->assertForbidden();
    $this->actingAs($member)
        ->get(route('groups.dashboard', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('group.current_user_role', GroupMembership::ROLE_MEMBER)
            ->where('group.features.availability_minimum_role', 'moderator')
        );

    $this->actingAs($moderator)
        ->get(route('groups.dashboard.availability', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('overview.member_count', 2)
            ->where('overview.buckets.0.available_count', 2)
        );
    $this->actingAs($moderator)
        ->getJson($selectionRoute)
        ->assertOk()
        ->assertJsonPath('data.total_members', 2)
        ->assertJsonPath('data.available_count', 2)
        ->assertJsonCount(2, 'data.members');
});

it('builds the seven day availability overview from member schedules', function () {
    $this->travelTo(now()->setDate(2026, 7, 13)->setTime(16, 15));

    $owner = User::factory()->create();
    $group = Group::factory()->create([
        'owner_id' => $owner->id,
        'group_type' => Group::TYPE_STATIC,
    ]);
    $group->features()->update(['availability_scheduler_enabled' => true]);

    app(GroupAvailabilityScheduleService::class)->save($group, $owner, [
        'cycle_weeks' => 1,
        'repeats' => true,
        'lock_weekends' => false,
        'starts_on' => now()->startOfWeek()->toDateString(),
        'timezone' => config('app.timezone'),
        'windows' => [
            [
                'cycle_week' => 0,
                'weekday' => now()->isoWeekday(),
                'status' => 'available',
                'starts_at' => '16:00',
                'ends_at' => '20:00',
            ],
        ],
        'exceptions' => [],
    ]);

    $this->actingAs($owner)
        ->get(route('groups.dashboard.availability', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('overview.buckets', 168)
            ->where('overview.member_count', 1)
            ->where('overview.buckets.0.available_count', 1)
            ->where('overview.buckets.3.available_count', 1)
            ->where('overview.buckets.4.available_count', 0)
        );

    $selectionRoute = route('groups.dashboard.availability.selection', [
        'group' => $group,
        'starts_at' => now()->startOfHour()->toIso8601String(),
        'ends_at' => now()->startOfHour()->addHours(5)->toIso8601String(),
    ]);

    $this->actingAs($owner)
        ->getJson($selectionRoute)
        ->assertOk()
        ->assertJsonPath('data.total_members', 1)
        ->assertJsonPath('data.available_count', 1)
        ->assertJsonPath('data.highest_overlap', 1)
        ->assertJsonCount(10, 'data.slots')
        ->assertJsonCount(1, 'data.members')
        ->assertJsonPath('data.members.0.name', $owner->name);

    app(GroupAvailabilityScheduleService::class)->save($group, $owner, [
        'cycle_weeks' => 1,
        'repeats' => true,
        'lock_weekends' => false,
        'on_hiatus' => true,
        'starts_on' => now()->startOfWeek()->toDateString(),
        'timezone' => config('app.timezone'),
        'windows' => [
            [
                'cycle_week' => 0,
                'weekday' => now()->isoWeekday(),
                'status' => 'available',
                'starts_at' => '16:00',
                'ends_at' => '20:00',
            ],
        ],
        'exceptions' => [],
    ]);

    $this->actingAs($owner)
        ->getJson($selectionRoute)
        ->assertOk()
        ->assertJsonPath('data.available_count', 0)
        ->assertJsonCount(0, 'data.members');
});

it('evaluates selected availability ranges in each member schedule timezone', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->create([
        'owner_id' => $owner->id,
        'group_type' => Group::TYPE_STATIC,
    ]);
    $group->features()->update(['availability_scheduler_enabled' => true]);

    app(GroupAvailabilityScheduleService::class)->save($group, $owner, [
        'cycle_weeks' => 1,
        'repeats' => true,
        'lock_weekends' => false,
        'on_hiatus' => false,
        'starts_on' => '2026-07-13',
        'timezone' => 'Europe/Paris',
        'windows' => [
            [
                'cycle_week' => 0,
                'weekday' => 1,
                'status' => 'available',
                'starts_at' => '18:00',
                'ends_at' => '20:00',
            ],
        ],
        'exceptions' => [],
    ]);

    $this->actingAs($owner)
        ->getJson(route('groups.dashboard.availability.selection', [
            'group' => $group,
            'starts_at' => '2026-07-13T16:00:00+00:00',
            'ends_at' => '2026-07-13T17:00:00+00:00',
        ]))
        ->assertOk()
        ->assertJsonPath('data.total_members', 1)
        ->assertJsonPath('data.available_count', 1)
        ->assertJsonPath('data.highest_overlap', 1)
        ->assertJsonPath('data.members.0.name', $owner->name);
});

it('validates and returns availability exceptions using the schedule date and keeps ongoing overnight exceptions', function () {
    $this->travelTo(CarbonImmutable::parse('2026-07-14T00:30:00Z'));
    $owner = User::factory()->create();
    $group = Group::factory()->create(['owner_id' => $owner->id, 'group_type' => Group::TYPE_COMMUNITY]);
    $group->features()->update(['availability_scheduler_enabled' => true]);
    $payload = [
        'cycle_weeks' => 1, 'repeats' => true, 'lock_weekends' => false, 'on_hiatus' => false,
        'starts_on' => '2026-07-13', 'timezone' => 'America/Los_Angeles', 'windows' => [],
        'exceptions' => [['date' => '2026-07-13', 'starts_at' => null, 'ends_at' => null]],
    ];
    $endpoint = route('groups.dashboard.availability.schedule.update', $group);
    $this->actingAs($owner)->put($endpoint, $payload)->assertSessionHasNoErrors();
    $this->get(route('groups.dashboard.availability', $group))->assertInertia(fn (Assert $page) => $page
        ->has('schedule.exceptions', 1)->where('schedule.exceptions.0.date', '2026-07-13'));

    // This date is still today on the UTC server, but already yesterday in Tokyo.
    $payload['timezone'] = 'Asia/Tokyo';
    $payload['exceptions'][0]['date'] = '2026-07-14';
    $this->travelTo(CarbonImmutable::parse('2026-07-14T23:30:00Z'));
    $this->put($endpoint, $payload)->assertSessionHasErrors('exceptions.0.date');

    // Yesterday's exception is still active until 05:00 in Los Angeles.
    $payload['timezone'] = 'America/Los_Angeles';
    $payload['exceptions'] = [['date' => '2026-07-13', 'starts_at' => '22:00', 'ends_at' => '05:00']];
    $this->travelTo(CarbonImmutable::parse('2026-07-14T11:30:00Z'));
    $this->put($endpoint, $payload)->assertSessionHasNoErrors();
    $this->get(route('groups.dashboard.availability', $group))->assertInertia(fn (Assert $page) => $page
        ->has('schedule.exceptions', 1)->where('schedule.exceptions.0.ends_at', '05:00'));
    $this->travelTo(CarbonImmutable::parse('2026-07-14T12:00:00Z'));
    $this->get(route('groups.dashboard.availability', $group))->assertInertia(fn (Assert $page) => $page
        ->has('schedule.exceptions', 0));
    $this->put($endpoint, $payload)->assertSessionHasErrors('exceptions.0.date');
});

it('allows admins to update discovery settings but forbids moderators', function () {
    $owner = User::factory()->create();
    $admin = User::factory()->create();
    $moderator = User::factory()->create();
    $group = Group::factory()->create([
        'owner_id' => $owner->id,
        'group_type' => Group::TYPE_COMMUNITY,
    ]);

    $group->memberships()->create([
        'user_id' => $admin->id,
        'role' => GroupMembership::ROLE_ADMIN,
        'joined_at' => now(),
    ]);
    $group->memberships()->create([
        'user_id' => $moderator->id,
        'role' => GroupMembership::ROLE_MODERATOR,
        'joined_at' => now(),
    ]);

    $this->actingAs($admin)
        ->put(route('groups.dashboard.discovery-settings.update', $group), [
            'primary_focuses' => ['progression', 'reclears'],
            'experience_expectation' => 'mixed',
            'voice_expectation' => 'preferred',
            'preferred_languages' => ['en', 'ja'],
            'tags' => ['Weekend Focus', 'weekend focus'],
            'active_timezone' => 'Europe/London',
            'active_days' => ['fri'],
            'active_start_time' => '21:00',
            'active_end_time' => '01:00',
        ])
        ->assertRedirect();

    $group->refresh();

    expect($group->primary_focuses)->toBe(['progression', 'reclears'])
        ->and($group->tags)->toBe(['Weekend Focus'])
        ->and($group->preferred_languages)->toBe(['en', 'ja'])
        ->and($group->active_end_time)->toBe('01:00');

    $this->actingAs($moderator)
        ->put(route('groups.dashboard.discovery-settings.update', $group), [
            'primary_focuses' => ['maps'],
        ])
        ->assertForbidden();
});
