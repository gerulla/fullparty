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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    app()->instance('env', 'local');
    Http::preventStrayRequests();
    $this->travelTo(now()->startOfSecond());
    $this->user = User::factory()->create();
    $this->character = Character::factory()->primary()->create(['user_id' => $this->user->id]);
    $this->group = Group::factory()->create();
    $this->version = ActivityTypeVersion::factory()->create([
        'layout_schema' => [], 'application_schema' => [], 'progress_schema' => [], 'prog_points' => [],
    ]);
    $this->application = function (array $runAttributes = [], array $applicationAttributes = []): ActivityApplication {
        $run = Activity::factory()->create([
            'group_id' => $this->group->id,
            'activity_type_version_id' => $this->version->id,
            'status' => Activity::STATUS_SCHEDULED,
            'starts_at' => now()->addDay(),
            ...$runAttributes,
        ]);

        return ActivityApplication::factory()->create([
            'user_id' => $this->user->id,
            'selected_character_id' => $this->character->id,
            'activity_id' => $run->id,
            'status' => ActivityApplication::STATUS_ASSIGNED,
            ...$applicationAttributes,
        ]);
    };
    $this->assignment = function (ActivityApplication $application, string $attendance = 'assigned', string $kind = 'roster', bool $ended = false): ActivitySlotAssignment {
        $slot = ActivitySlot::factory()->create([
            'activity_id' => $application->activity_id,
            'slot_key' => (string) Str::uuid(),
            'slot_kind' => $kind,
            'group_key' => $kind === 'roster' ? 'party-a' : $kind,
            'assigned_character_id' => $ended ? null : $application->selected_character_id,
        ]);

        return ActivitySlotAssignment::create([
            'activity_id' => $application->activity_id,
            'group_id' => $application->activity->group_id,
            'activity_slot_id' => $slot->id,
            'character_id' => $application->selected_character_id,
            'application_id' => $application->id,
            'attendance_status' => $attendance,
            'assigned_at' => now()->subDays(3),
            'ended_at' => $ended ? now()->subDay() : null,
        ]);
    };
});

it('limits and sorts four runs per character by run time, including unverified characters', function () {
    $characters = collect([$this->character,
        Character::factory()->unverified()->create(['user_id' => $this->user->id]),
    ]);
    $expected = [];
    foreach ($characters as $character) {
        foreach ([2, 5, 1, 4, 3] as $days) {
            $application = ($this->application)([
                'starts_at' => now()->addDays($days),
            ], [
                'selected_character_id' => $character->id,
                'created_at' => now()->subDays(10 - $days),
                'edited_at' => now(),
            ]);
            if ($days <= 4) {
                $expected[$character->id][$days] = $application->id;
            }
        }
    }

    $data = collect(app(V2HomeDataService::class)->applications($this->user));
    expect($data)->toHaveCount(8);
    foreach ($characters as $character) {
        ksort($expected[$character->id]);
        expect($data->where('selected_character_id', $character->id)->pluck('id')->all())
            ->toBe(array_values($expected[$character->id]));
    }
});

it('loads past runs lazily using the start time boundary even if completion has not been recorded', function () {
    $past = ($this->application)(['starts_at' => now()->subSecond(), 'status' => Activity::STATUS_ONGOING]);
    $atBoundary = ($this->application)(['starts_at' => now()]);
    ($this->application)(['starts_at' => null]);
    ($this->application)(['starts_at' => now()->subDays(2), 'status' => Activity::STATUS_DRAFT]);

    $this->actingAs($this->user)->get(route('dashboard', ['locale' => 'en']))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('applicationHistory')
            ->loadDeferredProps('v2-application-history', fn (Assert $page) => $page
                ->has('applicationHistory', 1)
                ->where('applicationHistory.0.id', $past->id)
                ->missing('applications')
                ->missing('applicationHistory.0.guest_access_token')
                ->missing('applicationHistory.0.run.secret_key')));
    expect(array_column(app(V2HomeDataService::class)->applications($this->user), 'id'))->toBe([$atBoundary->id]);
});

it('excludes other accounts, transferred characters and banned groups before applying the limit', function (bool $history) {
    $when = $history ? now()->subDay() : now()->addDay();
    $mine = ($this->application)(['starts_at' => $when]);
    $other = User::factory()->create();
    $otherCharacter = Character::factory()->create(['user_id' => $other->id]);
    ($this->application)(['starts_at' => $when], ['user_id' => $other->id, 'selected_character_id' => $otherCharacter->id]);
    ($this->application)(['starts_at' => $when], ['selected_character_id' => $otherCharacter->id]);
    $bannedGroup = Group::factory()->create();
    $bannedGroup->bans()->create(['user_id' => $this->user->id, 'banned_by_user_id' => $bannedGroup->owner_id]);
    ($this->application)(['starts_at' => $when, 'group_id' => $bannedGroup->id]);

    $data = $history ? app(V2HomeDataService::class)->applicationHistory($this->user) : app(V2HomeDataService::class)->applications($this->user);
    expect(array_column($data, 'id'))->toBe([$mine->id]);
})->with(['upcoming' => false, 'history' => true]);

it('shows actual placements and ignores stale slots for declined applications', function () {
    $approved = ($this->application)();
    $bench = ($this->application)([], ['status' => 'on_bench']);
    $declined = ($this->application)([], ['status' => 'declined']);
    ($this->assignment)($bench, kind: 'bench');
    ($this->assignment)($declined);

    $rows = collect(app(V2HomeDataService::class)->applications($this->user))->keyBy('id');
    expect($rows[$approved->id]['status'])->toBe('assigned')
        ->and($rows[$approved->id]['display_status'])->toBe('pending')
        ->and($rows[$bench->id]['display_status'])->toBe('on_bench')
        ->and($rows[$declined->id]['display_status'])->toBe('declined');
});

it('distinguishes fill-ins, standby and removed assignments in participation history', function () {
    $completed = ['starts_at' => now()->subDays(2), 'status' => Activity::STATUS_COMPLETE];
    $fillIn = ($this->application)($completed);
    $bench = ($this->application)($completed);
    $missing = ($this->application)($completed);
    $removed = ($this->application)($completed);
    ($this->assignment)($fillIn, 'checked_in', 'fill_in');
    ($this->assignment)($bench, kind: 'bench');
    ($this->assignment)($missing, 'missing', ended: true);
    ($this->assignment)($removed, ended: true);

    $statuses = collect(app(V2HomeDataService::class)->applicationHistory($this->user))->pluck('display_status', 'id');
    expect($statuses[$fillIn->id])->toBe('filled_in')
        ->and($statuses[$bench->id])->toBe('on_bench')
        ->and($statuses[$missing->id])->toBe('missing')
        ->and($statuses[$removed->id])->toBe('pending');
});

it('uses the selected character’s latest attendance unless the run was cancelled', function () {
    $application = ($this->application)(['starts_at' => now()->subDays(2)]);
    ($this->assignment)($application, 'missing', ended: true);
    $current = ($this->assignment)($application, 'checked_in');
    $current->update(['assigned_at' => now()->subDays(2)]);
    $otherCharacter = Character::factory()->create(['user_id' => $this->user->id]);
    $other = ($this->assignment)($application, 'late');
    $other->update(['character_id' => $otherCharacter->id, 'assigned_at' => now()->subDay()]);
    $other->slot->update(['assigned_character_id' => $otherCharacter->id]);

    $cancelled = ($this->application)(['starts_at' => now()->subDay(), 'status' => Activity::STATUS_CANCELLED]);
    ($this->assignment)($cancelled, 'missing', ended: true);

    $statuses = collect(app(V2HomeDataService::class)->applicationHistory($this->user))->pluck('display_status', 'id');
    expect($statuses[$application->id])->toBe('checked_in')
        ->and($statuses[$cancelled->id])->toBe('cancelled');
});
