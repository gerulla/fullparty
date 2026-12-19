<?php

use App\Models\Activity;
use App\Models\ActivityTypeVersion;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\User;
use App\Services\Dashboard\V2HomeDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->instance('env', 'local');
    Http::preventStrayRequests();
    $this->travelTo(now()->startOfSecond());
    $this->user = User::factory()->create();
    $this->group = function (string $role, int $daysAgo): Group {
        $group = Group::factory()->create([
            ...($role === GroupMembership::ROLE_OWNER ? ['owner_id' => $this->user->id] : []),
            'created_at' => now()->subDays(100),
            'updated_at' => now()->subDays($daysAgo),
        ]);
        if ($role === GroupMembership::ROLE_OWNER) {
            $group->memberships()->delete();
        } else {
            $group->memberships()->create(['user_id' => $this->user->id, 'role' => $role]);
        }

        return $group;
    };
});

it('prioritizes all managed groups over member groups and sorts that tier by recent activity', function () {
    $owner = ($this->group)('owner', 60);
    $admin = ($this->group)('admin', 5);
    $moderator = ($this->group)('moderator', 10);
    ($this->group)('member', 0);
    Group::factory()->create(['updated_at' => now()]);
    $banned = ($this->group)('admin', 0);
    $banned->bans()->create(['user_id' => $this->user->id, 'banned_by_user_id' => $banned->owner_id]);

    $groups = app(V2HomeDataService::class)->groups($this->user);
    expect(array_column($groups, 'id'))->toBe([$admin->id, $moderator->id, $owner->id])
        ->and($groups[0])->not->toHaveKey('discord_link_token_hash')
        ->and(array_column($groups, 'rank'))->toBe(['admin', 'mod', 'owner']);
});

it('fills remaining places with recently active member groups using run updates and completions', function () {
    $managed = ($this->group)('moderator', 80);
    $newRun = ($this->group)('member', 70);
    $completedRun = ($this->group)('member', 70);
    ($this->group)('member', 30);
    $version = ActivityTypeVersion::factory()->create(['layout_schema' => [], 'progress_schema' => [], 'prog_points' => []]);
    Activity::factory()->create([
        'group_id' => $newRun->id, 'activity_type_version_id' => $version->id,
        'status' => Activity::STATUS_SCHEDULED, 'starts_at' => now()->addMonths(2),
        'created_at' => now()->subDays(3), 'updated_at' => now()->subHours(2),
    ]);
    Activity::factory()->create([
        'group_id' => $completedRun->id, 'activity_type_version_id' => $version->id,
        'status' => Activity::STATUS_COMPLETE, 'starts_at' => now()->subDay(),
        'created_at' => now()->subDays(4), 'updated_at' => now()->subDays(2), 'completed_at' => now()->subHours(5),
    ]);

    $groups = app(V2HomeDataService::class)->groups($this->user);
    expect(array_column($groups, 'id'))->toBe([$managed->id, $newRun->id, $completedRun->id])
        ->and($groups[1]['last_activity_at'])->toBe(now()->subHours(2)->toIso8601String())
        ->and($groups[2]['last_activity_at'])->toBe(now()->subHours(5)->toIso8601String());

    expect($groups[0]['can_manage'])->toBeTrue()
        ->and($groups[0]['settings_href'])->toBe(route('groups.dashboard.settings', ['locale' => app()->getLocale(), 'group' => $managed->slug], false))
        ->and($groups[1]['can_manage'])->toBeFalse()
        ->and($groups[1]['settings_href'])->toBeNull();
    $this->actingAs($this->user)->get(route('groups.dashboard.settings', $newRun))->assertForbidden();
});
