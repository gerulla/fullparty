<?php

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Models\ActivitySlotAssignment;
use App\Models\ActivityTypeVersion;
use App\Models\Character;
use App\Models\Group;
use App\Models\User;
use App\Services\Dashboard\V2HomeDataService;
use App\Services\Runs\RunBrowseService;
use App\Services\Runs\RunParticipationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo(now()->startOfSecond());
    $this->viewer = User::factory()->create();
    $this->group = Group::factory()->open()->withMember($this->viewer)->create();
    $this->run = Activity::factory()->create([
        'group_id' => $this->group->id,
        'activity_type_version_id' => ActivityTypeVersion::factory()->create(['layout_schema' => []])->id,
        'status' => Activity::STATUS_SCHEDULED,
        'starts_at' => now()->addDay(),
        'is_public' => true,
    ]);
    $this->application = ActivityApplication::factory()->create([
        'activity_id' => $this->run->id,
        'user_id' => $this->viewer->id,
        'status' => ActivityApplication::STATUS_ASSIGNED,
    ]);
    $this->assign = function (string $kind = 'roster', string $attendance = 'assigned', bool $ended = false): ActivitySlotAssignment {
        $slot = ActivitySlot::factory()->create([
            'activity_id' => $this->run->id,
            'slot_kind' => $kind,
            'slot_key' => (string) Str::uuid(),
            'assigned_character_id' => $ended ? null : $this->application->selected_character_id,
        ]);

        return ActivitySlotAssignment::create([
            'activity_id' => $this->run->id,
            'group_id' => $this->group->id,
            'activity_slot_id' => $slot->id,
            'character_id' => $this->application->selected_character_id,
            'application_id' => $this->application->id,
            'attendance_status' => $attendance,
            'assigned_at' => now()->subHour(),
            'ended_at' => $ended ? now()->subMinute() : null,
        ]);
    };
    $this->statuses = fn () => app(RunParticipationService::class)
        ->statusesFor(Activity::whereKey($this->run->id)->get(), $this->viewer->id);
});

it('migrates legacy application placements without losing attendance or re-opening archived runs', function () {
    $this->application->update(['status' => 'approved']);
    $placement = ($this->assign)();
    $unplaced = ActivityApplication::factory()->for($this->run, 'activity')->create(['status' => 'on_bench']);
    $absent = ActivityApplication::factory()->for($this->run, 'activity')->create(['status' => 'approved']);
    ActivitySlotAssignment::create([
        'activity_id' => $this->run->id,
        'group_id' => $this->group->id,
        'activity_slot_id' => $placement->activity_slot_id,
        'character_id' => $absent->selected_character_id,
        'application_id' => $absent->id,
        'attendance_status' => 'missing',
        'assigned_at' => now()->subHour(),
        'ended_at' => now(),
    ]);
    $archived = ActivityApplication::factory()->for(Activity::factory()->state(['status' => 'complete']), 'activity')
        ->create(['status' => 'approved']);

    $migration = require database_path('migrations/2026_12_10_200000_rename_run_application_placement_status.php');
    $migration->up();
    expect($this->application->fresh()->status)->toBe('assigned')
        ->and($unplaced->fresh()->status)->toBe('pending')
        ->and($absent->fresh()->status)->toBe('assigned')
        ->and($archived->fresh()->status)->toBe('assigned');
    $migration->down();
    expect($this->application->fresh()->status)->toBe('approved')
        ->and($unplaced->fresh()->status)->toBe('pending');
});

it('only returns private joining details for a current placement on the overview', function () {
    $url = route('groups.activities.overview', [$this->group, $this->run]);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->missing('activity.joining_instructions'));
    $this->run->update(['joining_instructions' => [
        'discord_required' => true, 'voice' => 'mic', 'gather_minutes' => 30,
        'invite_url' => 'https://discord.gg/raid', 'channel' => 'Raid Lobby', 'extra_steps' => 'Ask for the raid role.',
    ]]);
    $public = fn (Assert $page) => $page->where('activity.joining_instructions.voice', 'mic')
        ->missing('activity.joining_instructions.invite_url')->missing('activity.joining_instructions.channel')
        ->missing('activity.joining_instructions.extra_steps');
    $this->get($url)->assertInertia($public);
    $this->actingAs($this->viewer)->get($url)->assertInertia($public);
    ($this->assign)();
    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('activity.joining_instructions.invite_url', 'https://discord.gg/raid')
        ->where('activity.joining_instructions.channel', 'Raid Lobby')->where('activity.joining_instructions.extra_steps', 'Ask for the raid role.'));
});

it('uses the same placement badge on upcoming home runs, home group runs and the group dashboard', function (string $kind, string $expected) {
    $assignment = ($this->assign)($kind);
    $home = app(V2HomeDataService::class);
    expect($home->upcomingRuns($this->viewer)[0]['participation_status'])->toBe($expected)
        ->and($home->groupRuns($this->viewer)[0]['runs'][0]['participation_status'])->toBe($expected)
        ->and($home->applications($this->viewer)[0]['display_status'])->toBe($expected);

    $this->actingAs($this->viewer)->get(route('groups.dashboard', $this->group))
        ->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('group.calendar_activities.0.participation_status', $expected)
        ->where('group.applied_activities.0.participation_status', $expected)
        ->missing('group.calendar_activities.0.slotAssignments')
        ->missing('group.calendar_activities.0.applications'));

    $this->get(route('groups.activities.overview', [$this->group, $this->run]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('viewer_participation.application.status', 'assigned')
            ->where('viewer_participation.application.view_url', route('groups.activities.application', [$this->group, $this->run, 'view' => 'status']))
            ->where('viewer_participation.placement.slot_id', $assignment->activity_slot_id)
            ->where('viewer_participation.placement.slot_kind', $kind)
            ->where('viewer_participation.placement.character_name', $this->application->selectedCharacter->name));
})->with(['roster' => ['roster', 'assigned'], 'bench' => ['bench', 'on_bench'], 'fill-in' => ['fill_in', 'filled_in']]);

it('shows a directly assigned seat in both finder carousels and search results without an application', function () {
    $this->application->delete();
    $character = Character::factory()->create(['user_id' => $this->viewer->id]);
    $slot = ActivitySlot::factory()->assignedTo($character)->create(['activity_id' => $this->run->id]);
    ActivitySlot::factory()->create(['activity_id' => $this->run->id, 'slot_key' => 'open-slot']);
    $assignment = $slot->assignments()->create([
        'activity_id' => $this->run->id, 'group_id' => $this->group->id, 'character_id' => $character->id,
        'assigned_at' => now(), 'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
    ]);

    $this->actingAs($this->viewer);
    $rows = collect(app(RunBrowseService::class)->sections($this->viewer))->keyBy('id');
    expect($rows['recommended']['runs'][0]['participation_status'])->toBe('assigned');
    $this->getJson(route('dashboard.runs.discover', ['timezone' => 'UTC']))->assertOk()
        ->assertJsonPath('cards.0.id', $this->run->id)->assertJsonPath('cards.0.participation_status', 'assigned');

    $assignment->update(['ended_at' => now()]);
    expect(($this->statuses)())->toBe([]);
});

it('shows only the authenticated viewer’s application and gives it the same editability as the form', function () {
    $this->viewer->update(['platforms' => ['pc', 'xbox']]);
    $overview = route('groups.activities.overview', [$this->group, $this->run]);
    $form = route('groups.activities.application', [$this->group, $this->run]);
    $status = $form.'?view=status';
    $guestToken = Str::random(40);
    ActivityApplication::factory()->create(['activity_id' => $this->run->id, 'user_id' => null, 'guest_access_token' => $guestToken]);
    $this->get($overview)->assertOk()->assertDontSee($guestToken)
        ->assertInertia(fn (Assert $page) => $page->where('viewer_participation', null));
    $this->get($status)->assertNotFound();
    $this->getJson($status)->assertNotFound();
    $this->actingAs(User::factory()->create())->get($overview)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('viewer_participation', null));
    $this->get($status)->assertNotFound();
    $this->getJson($status)->assertNotFound();

    $withdrawn = ActivityApplication::factory()->create([
        'activity_id' => $this->run->id, 'user_id' => $this->viewer->id, 'status' => ActivityApplication::STATUS_WITHDRAWN,
    ]);
    $selected = $status.'&application_id='.$withdrawn->id;
    $this->getJson($selected)->assertNotFound();
    $this->actingAs($this->viewer)->get($overview)->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('viewer_participation.application.status', 'assigned')
            ->where('viewer_participation.application.can_edit', true)
            ->where('viewer_participation.application.url', $form)
            ->where('viewer_participation.application.view_url', $status)
            ->where('viewer_participation.application.character_name', $this->application->applicant_character_name)
            ->where('viewer_participation.placement', null)
            ->missing('viewer_participation.application.notes')->missing('viewer_participation.application.guest_access_token'));
    $this->getJson($selected)->assertOk()->assertJsonPath('application.id', $withdrawn->id)
        ->assertJsonPath('application.platforms', ['pc', 'xbox'])
        ->assertJsonPath('participationStatus', 'withdrawn')->assertJsonPath('confirmation.can_edit', false);
    $foreign = ActivityApplication::factory()->create(['activity_id' => $this->run->id]);
    $this->getJson($status.'&application_id='.$foreign->id)->assertNotFound();
    $this->get($status)->assertRedirect($overview.'?view=application&application_id='.$this->application->id);
    $this->get($selected)->assertRedirect($overview.'?view=application&application_id='.$withdrawn->id);

    $this->application->update(['status' => ActivityApplication::STATUS_DECLINED]);
    $this->get($overview)->assertInertia(fn (Assert $page) => $page
        ->where('viewer_participation.application.can_edit', false)->where('viewer_participation.application.url', $form));
    $this->get($form)->assertRedirect($overview.'?view=apply');
    $this->getJson($status)->assertOk()->assertJsonPath('application.status', 'declined')
        ->assertJsonPath('confirmation.can_edit', false)->assertJsonPath('confirmation.show_edit', true);

    $this->application->update(['status' => ActivityApplication::STATUS_ASSIGNED]);
    $this->application->answers()->create([
        'question_key' => 'experience', 'question_label' => ['en' => 'Experience'],
        'question_type' => 'textarea', 'value' => 'Practiced through enrage.',
    ]);
    ($this->assign)();
    foreach ([Activity::STATUS_COMPLETE, Activity::STATUS_CANCELLED] as $runStatus) {
        $this->run->update(['status' => $runStatus]);
        if ($runStatus === Activity::STATUS_CANCELLED) {
            $this->application->update(['status' => ActivityApplication::STATUS_CANCELLED]);
        }
        $this->get($overview)->assertInertia(fn (Assert $page) => $page
            ->where('viewer_participation.application.view_url', $status)->where('viewer_participation.application.can_edit', false));
        $this->get($form)->assertRedirect($overview.'?view=apply');
        $this->get($status)->assertRedirect($overview.'?view=application&application_id='.$this->application->id);
        $this->getJson($status)->assertOk()
            ->assertJsonPath('application.id', $this->application->id)
            ->assertJsonPath('application.answers.experience', 'Practiced through enrage.')
            ->assertJsonPath('participationStatus', $runStatus === Activity::STATUS_CANCELLED ? 'cancelled' : 'assigned')
            ->assertJsonPath('confirmation.can_edit', false)->assertJsonPath('confirmation.show_edit', false)->assertJsonPath('confirmation.can_withdraw', false)
            ->assertJsonMissingPath('activity')->assertJsonMissingPath('guestAccessToken');
        $this->put($status)->assertNotFound();
    }
    $this->actingAs(User::factory()->create())->get($status)->assertNotFound();
    $this->actingAs($this->viewer);
    $this->run->update(['status' => Activity::STATUS_SCHEDULED]);

    $this->application->update(['status' => ActivityApplication::STATUS_WITHDRAWN]);
    $this->get($overview)->assertInertia(fn (Assert $page) => $page
        ->where('viewer_participation.application.status', 'withdrawn')
        ->where('viewer_participation.application.view_url', $status)
        ->where('viewer_participation.application.url', null)->where('permissions.can_apply', true));
    $this->get($form)->assertRedirect($overview.'?view=apply');
    $this->getJson($form)->assertOk()->assertJsonPath('application', null);
    $this->getJson($status)->assertOk()->assertJsonPath('application.status', 'withdrawn')
        ->assertJsonPath('confirmation.can_edit', false)->assertJsonPath('confirmation.show_edit', false);
});

it('recognizes a legacy manual bench seat and drops ended or transferred placements', function () {
    $overview = route('groups.activities.overview', [$this->group, $this->run]);
    $assignment = ($this->assign)();
    $assignment->update(['ended_at' => now()]);
    $this->actingAs($this->viewer)->get($overview)->assertInertia(fn (Assert $page) => $page
        ->where('viewer_participation.placement', null)->where('viewer_participation.application.marked_missing', false));
    $assignment->update(['attendance_status' => 'missing']);
    $this->get($overview)->assertInertia(fn (Assert $page) => $page
        ->where('viewer_participation.placement', null)->where('viewer_participation.application.marked_missing', true));
    $assignment->update(['ended_at' => null, 'attendance_status' => 'assigned']);
    $newOwner = User::factory()->create();
    $this->application->selectedCharacter->update(['user_id' => $newOwner->id]);
    $this->get($overview)->assertInertia(fn (Assert $page) => $page->where('viewer_participation.placement', null));
    $this->actingAs($newOwner)->get($overview)->assertInertia(fn (Assert $page) => $page->where('viewer_participation', null));
    $statuses = fn () => app(RunParticipationService::class)->statusesFor(Activity::whereKey($this->run->id)->get(), $newOwner->id);
    expect($statuses())->toBe([]);

    $manual = Character::factory()->create(['user_id' => $newOwner->id]);
    ActivitySlot::factory()->assignedTo($manual)->create([
        'activity_id' => $this->run->id, 'group_key' => 'bench', 'slot_key' => 'legacy-bench', 'group_label' => ['en' => 'Bench'],
    ]);
    $this->get($overview)->assertInertia(fn (Assert $page) => $page
        ->where('viewer_participation.application', null)
        ->where('viewer_participation.placement.slot_kind', 'bench')
        ->where('viewer_participation.placement.character_name', $manual->name));
    expect($statuses()[$this->run->id])->toBe('on_bench');
});

it('preserves decisions, attendance and cancellation precedence on cards', function (string $applicationStatus, string $kind, string $attendance, bool $ended, bool $past, string $runStatus, string $expected) {
    $this->application->update(['status' => $applicationStatus]);
    $this->run->update(['status' => $runStatus, 'starts_at' => $past ? now()->subHour() : now()->addDay()]);
    ($this->assign)($kind, $attendance, $ended);

    expect(($this->statuses)()[$this->run->id])->toBe($expected);
})->with([
    'removed placement' => ['assigned', 'roster', 'assigned', true, false, 'scheduled', 'pending'],
    'declined with stale placement' => ['declined', 'roster', 'assigned', false, false, 'scheduled', 'declined'],
    'withdrawn with stale placement' => ['withdrawn', 'roster', 'assigned', false, false, 'scheduled', 'withdrawn'],
    'checked in' => ['assigned', 'roster', 'checked_in', false, true, 'ongoing', 'checked_in'],
    'late' => ['assigned', 'roster', 'late', false, true, 'ongoing', 'late'],
    'missing and removed' => ['assigned', 'roster', 'missing', true, true, 'ongoing', 'missing'],
    'filled in' => ['assigned', 'fill_in', 'checked_in', false, true, 'ongoing', 'filled_in'],
    'late fill in' => ['assigned', 'fill_in', 'late', false, true, 'ongoing', 'late'],
    'cancelled run' => ['assigned', 'roster', 'checked_in', false, true, 'cancelled', 'cancelled'],
]);

it('prefers the current application over withdrawn attempts and never uses another account or guest application', function () {
    $this->application->update(['status' => ActivityApplication::STATUS_WITHDRAWN]);
    $current = ActivityApplication::factory()->create([
        'activity_id' => $this->run->id, 'user_id' => $this->viewer->id, 'status' => ActivityApplication::STATUS_PENDING,
    ]);
    ActivityApplication::factory()->create([
        'activity_id' => $this->run->id, 'user_id' => $this->viewer->id, 'status' => ActivityApplication::STATUS_WITHDRAWN,
    ]);
    ActivityApplication::factory()->create(['activity_id' => $this->run->id, 'user_id' => null]);
    ActivityApplication::factory()->create(['activity_id' => $this->run->id]);
    expect(($this->statuses)()[$this->run->id])->toBe('pending');
    $current->update(['status' => ActivityApplication::STATUS_WITHDRAWN]);
    expect(($this->statuses)()[$this->run->id])->toBe('withdrawn');

    $runs = Activity::whereKey($this->run->id)->get();
    expect(app(RunParticipationService::class)->statusesFor($runs, User::factory()->create()->id))->toBe([])
        ->and(app(RunParticipationService::class)->statusesFor($runs, null))->toBe([]);
});

it('loads only the latest assignment per character and ignores other characters and transferred ownership', function () {
    $this->run->update(['starts_at' => now()->subHour(), 'status' => Activity::STATUS_ONGOING]);
    ($this->assign)(attendance: 'missing', ended: true);
    $current = ($this->assign)(attendance: 'checked_in');
    $current->update(['assigned_at' => now()->subMinutes(10)]);
    $other = ($this->assign)(attendance: 'late');
    $otherCharacter = Character::factory()->create(['user_id' => $this->viewer->id]);
    $other->update(['character_id' => $otherCharacter->id, 'assigned_at' => now()]);
    $other->slot->update(['assigned_character_id' => $otherCharacter->id]);
    $runs = Activity::whereKey($this->run->id)->get();
    expect(app(RunParticipationService::class)->statusesFor($runs, $this->viewer->id)[$this->run->id])->toBe('checked_in')
        ->and($runs->first()->slotAssignments)->toHaveCount(1);

    $this->application->selectedCharacter->update(['user_id' => User::factory()->create()->id]);
    expect(($this->statuses)()[$this->run->id])->toBe('pending');
});

it('loads statuses for multiple runs together without mixing placements or querying per card', function () {
    ($this->assign)();
    $expected = [$this->run->id => 'assigned'];
    foreach (['pending' => 'pending', 'assigned' => 'pending', 'on_bench' => 'pending', 'withdrawn' => 'withdrawn'] as $status => $badge) {
        $run = Activity::factory()->create([
            'group_id' => $this->group->id,
            'activity_type_version_id' => $this->run->activity_type_version_id,
            'starts_at' => now()->addDay(),
            'status' => Activity::STATUS_SCHEDULED,
        ]);
        ActivityApplication::factory()->create([
            'activity_id' => $run->id, 'user_id' => $this->viewer->id, 'status' => $status,
            'selected_character_id' => $this->application->selected_character_id,
        ]);
        $expected[$run->id] = $badge;
    }
    $runs = Activity::whereKey(array_keys($expected))->get();
    DB::enableQueryLog();
    try {
        DB::flushQueryLog();
        $statuses = app(RunParticipationService::class)->statusesFor($runs, $this->viewer->id);
        expect($statuses)->toHaveCount(count($expected))
            ->and(DB::getQueryLog())->toHaveCount(2);
        foreach ($expected as $activityId => $status) {
            expect($statuses[$activityId])->toBe($status);
        }
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }
});
