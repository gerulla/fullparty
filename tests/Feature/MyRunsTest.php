<?php

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Models\Character;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('shows hosted, applied, placed, followed and bookmarked runs once in the requested calendar grid', function () {
    $user = User::factory()->create();
    $character = Character::factory()->for($user)->create();
    $run = fn (array $attributes = []) => Activity::factory()->create([
        'status' => Activity::STATUS_SCHEDULED, 'starts_at' => '2026-11-10 18:00:00', ...$attributes,
    ]);
    $hosted = $run(['organized_by_user_id' => $user->id]);
    $applied = $run();
    ActivityApplication::factory()->for($applied)->for($user)->create();
    $bench = $run();
    ActivitySlot::factory()->for($bench)->assignedTo($character)->create([
        'slot_key' => 'calendar-bench', 'slot_kind' => ActivitySlot::SLOT_KIND_BENCH,
    ]);
    $bookmarked = $run(['starts_at' => '2026-10-31 23:30:00']);
    $followed = $run(['external_signup_url' => 'https://example.com/signup']);
    $followed->followers()->attach($user);
    $lastSunday = $run(['starts_at' => '2027-01-17 18:00:00']);
    $later = $run(['starts_at' => '2027-01-19 00:00:00']);
    $user->savedActivities()->attach([$bookmarked->id, $applied->id, $hosted->id, $bench->id, $lastSunday->id, $later->id]);
    $unrelated = $run();
    $user->runListGroups()->attach($unrelated->group_id);
    foreach ([ActivityApplication::STATUS_WITHDRAWN, ActivityApplication::STATUS_DECLINED] as $status) {
        ActivityApplication::factory()->for($run())->for($user)->create(['status' => $status]);
    }

    $rows = $this->actingAs($user)->getJson(route('account.runs.index', ['start' => '2026-11-01']))
        ->assertOk()->assertJsonPath('range_start', '2026-10-26')->json('activities');
    expect(collect($rows)->pluck('id')->all())->toBe([$bookmarked->id, $hosted->id, $applied->id, $bench->id, $followed->id]);
    $byRun = collect($rows)->keyBy('id');
    expect($byRun[$bookmarked->id]['is_saved'])->toBeTrue()
        ->and(collect($rows)->where('is_bookmark_only', true)->pluck('id')->all())->toBe([$bookmarked->id])
        ->and($byRun[$applied->id]['participation_status'])->toBe('pending')
        ->and($byRun[$followed->id]['is_following'])->toBeTrue()
        ->and($byRun[$followed->id]['is_external'])->toBeTrue()
        ->and($byRun[$followed->id]['is_saved'])->toBeFalse()
        ->and($byRun[$followed->id]['participation_status'])->toBeNull()
        ->and($byRun[$bench->id]['participation_status'])->toBe('on_bench');

    $this->getJson(route('account.runs.index', ['start' => '2026-12-21']))->assertOk()
        ->assertJsonCount(1, 'activities')->assertJsonPath('activities.0.id', $lastSunday->id);
});

it('lets users add and remove an accessible group from my runs', function () {
    $user = User::factory()->create();
    $group = Group::factory()->open()->create();

    $this->actingAs($user)
        ->post(route('groups.run-list.store', $group))
        ->assertOk()
        ->assertJsonPath('is_in_my_runs', true);

    $this->assertDatabaseHas('user_run_list_groups', [
        'user_id' => $user->id,
        'group_id' => $group->id,
    ]);

    $this->get(route('groups.dashboard', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('group.is_in_my_runs', true));

    $this->delete(route('groups.run-list.destroy', $group))
        ->assertOk()
        ->assertJsonPath('is_in_my_runs', false);

    $this->assertDatabaseMissing('user_run_list_groups', [
        'user_id' => $user->id,
        'group_id' => $group->id,
    ]);
});

it('does not let users add an inaccessible group to my runs', function () {
    $user = User::factory()->create();
    $group = Group::factory()->inviteOnly()->create();

    $this->actingAs($user)
        ->post(route('groups.run-list.store', $group))
        ->assertNotFound();

    $this->assertDatabaseMissing('user_run_list_groups', [
        'user_id' => $user->id,
        'group_id' => $group->id,
    ]);
});

it('renders the personal calendar with the hosting group and its management permissions', function () {
    $this->travelTo(Carbon::parse('2026-11-25 12:00:00', 'UTC'));
    $user = User::factory()->create();
    $group = Group::factory()->create(['owner_id' => $user->id]);
    $run = Activity::factory()->for($group)->create(['starts_at' => now('UTC'), 'status' => Activity::STATUS_DRAFT]);

    $this->actingAs($user)->get(route('account.runs.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Dashboard/Account/MyCalendar')
            ->where('range_start', '2026-11-23')
            ->has('activities', 1)
            ->where('activities.0.id', $run->id)
            ->where('activities.0.group.slug', $group->slug)
            ->where('activities.0.group.href', route('groups.dashboard', $group, false))
            ->where('activities.0.group.can_manage_activities', true)
            ->where('group_dashboard', null));
});
