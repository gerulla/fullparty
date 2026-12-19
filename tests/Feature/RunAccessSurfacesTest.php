<?php

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlotAssignment;
use App\Models\Character;
use App\Models\Group;
use App\Models\User;
use App\Services\Dashboard\HomeActivityOverviewDataService;
use App\Services\Dashboard\HomeBannerDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('updates group preview counts as a viewer joins, becomes a moderator and is banned', function () {
    $viewer = User::factory()->create();
    $group = Group::factory()->open()->create();
    $public = Activity::factory()->for($group)->complete()->create(['starts_at' => now()->subDays(3)]);
    Activity::factory()->count(6)->for($group)->complete()->private()->create([
        'starts_at' => now()->subDay(),
        'activity_type_version_id' => $public->activity_type_version_id,
    ]);
    Activity::factory()->for($group)->create([
        'status' => Activity::STATUS_DRAFT,
        'activity_type_version_id' => $public->activity_type_version_id,
    ]);

    $url = route('groups.details', $group);
    $this->actingAs($viewer)->getJson($url)->assertOk()
        ->assertJsonPath('data.stats.run_count', 1)
        ->assertJsonPath('data.recent_runs.0.id', $public->id)
        ->assertJsonPath('data.activity_summary.completed_runs', 1)
        ->assertJsonPath('data.content_items.0.total_runs', 1);

    $membership = $group->memberships()->create(['user_id' => $viewer->id, 'role' => 'member', 'joined_at' => now()]);
    $this->getJson($url)->assertJsonPath('data.stats.run_count', 7)->assertJsonCount(6, 'data.recent_runs');
    $membership->update(['role' => 'moderator']);
    $this->getJson($url)->assertJsonPath('data.stats.run_count', 8)->assertJsonPath('data.stats.completed_run_count', 7);
    $group->bans()->create(['user_id' => $viewer->id, 'banned_by_user_id' => $group->owner_id]);
    $this->getJson($url)->assertJsonPath('data.stats.run_count', 0)->assertJsonCount(0, 'data.recent_runs');
});

it('rechecks calendar bookmark access for private runs, drafts and group bans', function () {
    $viewer = User::factory()->create();
    $group = Group::factory()->inviteOnly()->create();
    $public = Activity::factory()->for($group)->create(['status' => Activity::STATUS_SCHEDULED, 'starts_at' => now()]);
    $private = Activity::factory()->for($group)->private()->create(['status' => Activity::STATUS_SCHEDULED, 'starts_at' => now()]);
    $draft = Activity::factory()->for($group)->create(['status' => Activity::STATUS_DRAFT, 'starts_at' => now()]);
    $viewer->savedActivities()->attach([$public->id, $private->id, $draft->id]);

    $this->actingAs($viewer)->get(route('account.runs.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('activities', 1)
            ->where('activities.0.id', $public->id)
            ->where('activities.0.group.href', route('groups.index', ['group' => $group->slug], false)));

    $group->update(['is_visible' => false]);
    $this->getJson(route('account.runs.index'))->assertOk()
        ->assertJsonPath('activities.0.group.name', $group->name)
        ->assertJsonPath('activities.0.group.href', null);

    $group->bans()->create(['user_id' => $viewer->id, 'banned_by_user_id' => $group->owner_id]);
    $this->get(route('account.runs.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('activities', 0));
});

it('lets users remove their own saved runs after losing access without exposing or changing other bookmarks', function (string $reason) {
    $viewer = User::factory()->create();
    $other = User::factory()->create();
    $run = Activity::factory()->create(['status' => Activity::STATUS_SCHEDULED]);
    $viewer->savedActivities()->attach($run);
    $other->savedActivities()->attach($run);
    match ($reason) {
        'archived' => $run->update(['status' => Activity::STATUS_COMPLETE]),
        'banned' => $run->group->bans()->create(['user_id' => $viewer->id, 'banned_by_user_id' => $run->group->owner_id]),
    };

    $this->actingAs($viewer)->deleteJson(route('dashboard.runs.unsave', $run))->assertOk()->assertExactJson(['saved' => false]);
    expect($viewer->savedActivities()->whereKey($run->id)->exists())->toBeFalse()
        ->and($other->savedActivities()->whereKey($run->id)->exists())->toBeTrue();
    $this->deleteJson(route('dashboard.runs.unsave', $run))->assertNotFound();
    $this->postJson(route('dashboard.runs.save', $run))->assertNotFound();
    $this->get(route('groups.activities.overview', [$run->group, $run]))
        ->assertStatus($reason === 'archived' ? 200 : 404);
})->with(['archived', 'banned']);

it('requires sign-in for member applications and retains the intended application URL', function () {
    $run = Activity::factory()->create([
        'status' => Activity::STATUS_SCHEDULED, 'needs_application' => true, 'allow_guest_applications' => false,
    ]);
    $overview = route('groups.activities.overview', [$run->group, $run, 'view' => 'apply']);
    $url = route('groups.activities.application', [$run->group, $run]);
    $this->get($url)->assertRedirect($overview);
    $this->get($overview)->assertOk()->assertSessionHas('url.intended', $url)
        ->assertInertia(fn (Assert $page) => $page->where('permissions.requires_login', true)
            ->where('permissions.can_apply_as_guest', false));

    $this->actingAs(User::factory()->create())->getJson($url)->assertOk()
        ->assertJsonPath('acceptsApplications', true)->assertJsonPath('permissions.can_apply', true);
    $run->update(['status' => Activity::STATUS_ONGOING]);
    $this->getJson($url)->assertOk()
        ->assertJsonPath('acceptsApplications', false)->assertJsonPath('permissions.can_apply', false);
});

it('offers guest slot selection only when guests are enabled', function () {
    $run = Activity::factory()->create([
        'status' => Activity::STATUS_SCHEDULED, 'needs_application' => false, 'allow_guest_applications' => false,
    ]);
    $url = route('groups.activities.overview', [$run->group, $run]);
    $this->get($url)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('permissions.requires_login', true)
            ->where('permissions.can_self_assign_as_guest', false));
    $run->update(['allow_guest_applications' => true]);
    $this->get($url)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('permissions.can_self_assign_as_guest', true)
            ->where('permissions.can_self_assign', false));
    $this->actingAs(User::factory()->create())->get($url)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('permissions.requires_login', false)
            ->where('permissions.can_self_assign', true));
});

it('excludes inaccessible runs from finder pagination and saved result totals', function () {
    $viewer = User::factory()->create();
    $group = Group::factory()->inviteOnly()->create();
    $public = Activity::factory()->count(11)->for($group)->create([
        'status' => Activity::STATUS_SCHEDULED, 'starts_at' => now()->addDay(),
    ]);
    $private = Activity::factory()->count(2)->for($group)->private()->create([
        'status' => Activity::STATUS_SCHEDULED, 'starts_at' => now()->addHour(),
        'activity_type_version_id' => $public->first()->activity_type_version_id,
    ]);
    $viewer->savedActivities()->attach($public->pluck('id')->merge($private->pluck('id')));
    foreach ([false, true] as $savedOnly) {
        $params = ['timezone' => 'UTC', 'saved_only' => $savedOnly];
        $first = $this->actingAs($viewer)->getJson(route('dashboard.runs.discover', $params))
            ->assertOk()->assertJsonCount(10, 'items')->assertJsonPath('meta.total', 11)->json('ids');
        $second = $this->getJson(route('dashboard.runs.discover', [...$params, 'page' => 2]))
            ->assertOk()->assertJsonCount(1, 'items')->assertJsonPath('meta.total', 11)->json('ids');
        expect([...$first, ...$second])->toEqualCanonicalizing($public->pluck('id')->all());
    }
});

it('keeps personal history but removes inaccessible links and skips hidden upcoming reminders before limiting', function (string $participation) {
    $viewer = User::factory()->create();
    $character = Character::factory()->for($viewer)->create();
    $private = Activity::factory()->private()->create(['status' => Activity::STATUS_SCHEDULED, 'starts_at' => now()->addHour()]);
    $public = Activity::factory()->create(['status' => Activity::STATUS_SCHEDULED, 'starts_at' => now()->addHours(2)]);
    foreach ([$private, $public] as $run) {
        if ($participation === 'application') {
            ActivityApplication::factory()->for($viewer)->for($run)->create([
                'selected_character_id' => $character->id, 'status' => ActivityApplication::STATUS_ASSIGNED,
            ]);
        } else {
            $slot = $run->slots()->firstOrFail();
            $slot->update(['assigned_character_id' => $character->id]);
            if ($participation === 'assignment') {
                ActivitySlotAssignment::query()->create([
                    'activity_id' => $run->id, 'activity_slot_id' => $slot->id, 'group_id' => $run->group_id,
                    'character_id' => $character->id, 'ended_at' => null, 'assigned_at' => now(),
                    'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
                ]);
            }
        }
    }
    // The application factory adds membership; model a participant who has since left.
    $private->group->memberships()->where('user_id', $viewer->id)->delete();
    $this->actingAs($viewer);
    expect(app(HomeBannerDataService::class)->detailsForUser($viewer)['next_run']['activity_id'])->toBe($public->id);
    $overview = app(HomeActivityOverviewDataService::class)->forUser($viewer);
    expect(collect($overview['runs'])->firstWhere('activity_id', $private->id)['href'])->toBeNull()
        ->and(collect($overview['runs'])->firstWhere('activity_id', $public->id)['href'])->not->toBeNull();
    if ($participation === 'application') {
        expect(collect($overview['applications'])->firstWhere('activity.id', $private->id)['href'])->toBeNull();
    }
})->with(['application', 'assignment']);
