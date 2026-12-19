<?php

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Models\ActivitySlotAssignment;
use App\Models\ActivityTypeVersion;
use App\Models\Character;
use App\Models\Group;
use App\Models\User;
use App\Services\FFLogs\CharacterZoneProgressFetcher;
use App\Services\Groups\ActivityCompletionService;
use App\Services\Groups\ApplicantQueue\ApplicantRecordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

function applicantRecordSetup(): array
{
    Http::preventStrayRequests();
    $owner = User::factory()->create();
    $group = Group::factory()->create(['owner_id' => $owner->id]);
    $version = ActivityTypeVersion::factory()->create([
        'fflogs_zone_id' => 60, 'difficulty' => 'savage', 'slot_schema' => [], 'application_schema' => [], 'bench_size' => 0,
        'layout_schema' => ['groups' => [['key' => 'party-a', 'label' => ['en' => 'Party A'], 'size' => 1]]],
        'progress_schema' => ['milestones' => [
            ['key' => 'first', 'label' => ['en' => 'First Boss', 'ja' => '最初のボス'], 'order' => 1, 'fflogs_matcher' => ['type' => 'encounter', 'encounter_id' => 101]],
            ['key' => 'second', 'label' => ['en' => 'Second Boss'], 'order' => 2, 'fflogs_matcher' => ['type' => 'encounter', 'encounter_id' => 102]],
        ]],
    ]);
    $activity = Activity::factory()->create(['group_id' => $group->id, 'activity_type_version_id' => $version->id, 'status' => Activity::STATUS_SCHEDULED]);
    $application = ActivityApplication::factory()->create(['activity_id' => $activity->id]);

    return [$owner, $group, $activity, $application];
}

function applicantRecordedRun(Activity $context, Character $character, array $overrides = [], int $kills = 2, float $progress = 73.25): Activity
{
    $run = Activity::factory()->create([
        'group_id' => $context->group_id, 'activity_type_id' => $context->activity_type_id,
        'activity_type_version_id' => $context->activity_type_version_id, 'status' => Activity::STATUS_ASSIGNED,
        'starts_at' => now()->subDays(2), ...$overrides,
    ]);
    $run->slots()->firstOrFail()->update(['assigned_character_id' => $character->id]);
    app(ActivityCompletionService::class)->complete($run, [
        'milestones' => ['first' => ['kills' => $kills], 'second' => ['kills' => 0, 'best_progress_percent' => $progress]],
    ], $context->group->owner_id);

    return $run;
}

function applicantRecordFetcher(array $encounters = []): void
{
    $fetcher = Mockery::mock(CharacterZoneProgressFetcher::class);
    $fetcher->shouldReceive('fetchEncounterProgressForCharacter')->andReturn(['encounters' => $encounters]);
    app()->instance(CharacterZoneProgressFetcher::class, $fetcher);
}

it('compares completed onsite runs with FFLogs by encounter ID and counts each run once', function () {
    [$owner, $group, $activity, $application] = applicantRecordSetup();
    $run = applicantRecordedRun($activity, $application->selectedCharacter);
    applicantRecordedRun($activity, $application->selectedCharacter, ['group_id' => Group::factory()->create()->id], 3, 83.5);
    foreach ([ActivitySlotAssignment::STATUS_CHECKED_IN, ActivitySlotAssignment::STATUS_LATE] as $status) {
        ActivitySlotAssignment::create([
            'activity_id' => $run->id, 'group_id' => $run->group_id, 'activity_slot_id' => $run->slots()->first()->id,
            'character_id' => $application->selected_character_id, 'attendance_status' => $status, 'assigned_at' => $run->starts_at,
        ]);
    }
    applicantRecordFetcher([
        ['encounter_id' => 102, 'name' => 'Different localized name', 'kills' => 0, 'progress' => 94],
        ['encounter_id' => 101, 'name' => 'First Boss', 'kills' => 12, 'progress' => 20],
        ['encounter_id' => 103, 'name' => 'Additional Boss', 'kills' => 1, 'progress' => 100],
    ]);

    $this->actingAs($owner)->getJson(route('groups.dashboard.activities.application-record', [$group, $activity, $application]))
        ->assertOk()->assertJsonCount(3, 'milestones')
        ->assertJsonPath('milestones.0.onsite', ['kills' => 5, 'progress_percent' => 100])
        ->assertJsonPath('milestones.0.fflogs', ['kills' => 12, 'progress_percent' => 100])
        ->assertJsonPath('milestones.1.onsite', ['kills' => 0, 'progress_percent' => 83.5])
        ->assertJsonPath('milestones.1.fflogs', ['kills' => 0, 'progress_percent' => 94])
        ->assertJsonPath('milestones.2.onsite', null);
});

it('keeps separate boss totals across exploration reclassification and repeated encounter placeholders', function () {
    [, , $activity, $application] = applicantRecordSetup();
    $keys = ['first', 'second', 'third', 'last'];
    $originalVersion = $activity->activityTypeVersion;
    $originalVersion->update([
        'fflogs_zone_id' => null,
        'progress_schema' => ['milestones' => collect($keys)->map(fn ($key, $index) => [
            'key' => $key, 'label' => ['en' => $key], 'order' => $index + 1,
            'fflogs_matcher' => ['type' => 'encounter', 'encounter_id' => '999999'],
        ])->all()],
    ]);
    $currentVersion = $originalVersion->replicate();
    $currentVersion->version = 2;
    $currentVersion->difficulty = 'exploration';
    $currentVersion->save();
    $activity->update(['activity_type_version_id' => $currentVersion->id]);
    $activity->unsetRelation('activityTypeVersion');

    foreach ([[1, 1, 0, 0], [1, 1, 1, 1], [1, 1, 1, 0], [1, 1, 1, 1]] as $index => $kills) {
        $run = Activity::factory()->create([
            'group_id' => $activity->group_id, 'activity_type_id' => $activity->activity_type_id,
            'activity_type_version_id' => $index === 0 ? $originalVersion->id : $currentVersion->id,
            'status' => Activity::STATUS_ASSIGNED, 'starts_at' => now()->subDays(30 - $index * 7),
        ]);
        $slot = $run->slots()->firstOrFail();
        $slot->update(['assigned_character_id' => $application->selected_character_id]);
        ActivitySlotAssignment::create([
            'activity_id' => $run->id, 'group_id' => $run->group_id, 'activity_slot_id' => $slot->id,
            'character_id' => $application->selected_character_id,
            'attendance_status' => ActivitySlotAssignment::STATUS_CHECKED_IN, 'assigned_at' => $run->starts_at,
        ]);
        app(ActivityCompletionService::class)->complete($run, [
            'milestones' => collect($keys)->mapWithKeys(fn ($key, $boss) => [$key => ['kills' => $kills[$boss]]])->all(),
        ], $activity->group->owner_id);
    }

    $result = app(ApplicantRecordService::class)->forApplication($activity, $application);
    expect(array_column(array_column($result['milestones'], 'onsite'), 'kills'))->toBe([4, 4, 3, 2]);
});

it('excludes unrelated runs and nonparticipating placements from applicant records', function () {
    [, , $activity, $application] = applicantRecordSetup();
    $character = $application->selectedCharacter;
    applicantRecordedRun($activity, Character::factory()->create());
    applicantRecordedRun($activity, $character)->update(['activity_type_id' => ActivityTypeVersion::factory()->create()->activity_type_id]);
    applicantRecordedRun($activity, $character)->slots()->firstOrFail()->update(['group_key' => 'bench']);
    applicantRecordedRun($activity, $character)->slots()->firstOrFail()->update(['slot_kind' => ActivitySlot::SLOT_KIND_FILL_IN, 'filled_group_key' => null]);

    $run = applicantRecordedRun($activity, $character);
    $slot = $run->slots()->firstOrFail();
    ActivitySlotAssignment::create([
        'activity_id' => $run->id, 'group_id' => $run->group_id, 'activity_slot_id' => $slot->id,
        'character_id' => $character->id, 'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
        'assigned_at' => $run->starts_at->copy()->subHour(), 'ended_at' => $run->starts_at->copy()->subMinute(),
    ]);
    $slot->update(['assigned_character_id' => null]);

    applicantRecordFetcher();
    $result = app(ApplicantRecordService::class)->forApplication($activity, $application);
    expect($result['milestones'][0]['onsite']['kills'])->toBe(0)
        ->and($result['milestones'][1]['onsite']['progress_percent'])->toEqual(0);
});

it('keeps historical participation and renamed milestones across activity versions', function () {
    [, , $activity, $application] = applicantRecordSetup();
    $run = applicantRecordedRun($activity, $application->selectedCharacter);
    $slot = $run->slots()->first();
    ActivitySlotAssignment::create([
        'activity_id' => $run->id, 'group_id' => $run->group_id, 'activity_slot_id' => $slot->id,
        'character_id' => $application->selected_character_id, 'attendance_status' => ActivitySlotAssignment::STATUS_LATE,
        'assigned_at' => $run->starts_at, 'ended_at' => $run->starts_at->copy()->addHour(),
    ]);
    $slot->update(['assigned_character_id' => null]);
    $oldVersion = $run->activityTypeVersion;
    $newVersion = $oldVersion->replicate();
    $newVersion->version = 2;
    $schema = $newVersion->progress_schema;
    $schema['milestones'][0]['key'] = 'renamed-first';
    $newVersion->progress_schema = $schema;
    $newVersion->save();
    $activity->update(['activity_type_version_id' => $newVersion->id]);
    $activity->unsetRelation('activityTypeVersion');
    applicantRecordFetcher();
    $result = app(ApplicantRecordService::class)->forApplication($activity, $application);
    expect($result['milestones'][0]['key'])->toBe('renamed-first')
        ->and($result['milestones'][0]['onsite']['kills'])->toBe(2);
});

it('preserves onsite records when FFLogs is unavailable', function () {
    [, , $activity, $application] = applicantRecordSetup();
    applicantRecordedRun($activity, $application->selectedCharacter);
    $fetcher = Mockery::mock(CharacterZoneProgressFetcher::class);
    $fetcher->shouldReceive('fetchEncounterProgressForCharacter')->once()->andThrow(new RuntimeException('Unavailable'));
    app()->instance(CharacterZoneProgressFetcher::class, $fetcher);
    $result = app(ApplicantRecordService::class)->forApplication($activity, $application);
    expect($result['fflogs_status'])->toBe('error')
        ->and($result['milestones'][0]['onsite']['kills'])->toBe(2)
        ->and($result['milestones'][0]['fflogs'])->toBeNull();
});

it('supports guest identity lookups and onsite records from their linked character', function () {
    [$owner, $group, $activity] = applicantRecordSetup();
    $guest = ActivityApplication::factory()->guest()->create(['activity_id' => $activity->id]);
    applicantRecordedRun($activity, $guest->selectedCharacter);
    $fetcher = Mockery::mock(CharacterZoneProgressFetcher::class);
    $fetcher->shouldReceive('fetchEncounterProgressForIdentity')->once()->andReturn(['encounters' => []]);
    app()->instance(CharacterZoneProgressFetcher::class, $fetcher);
    $this->actingAs($owner)->getJson(route('groups.dashboard.activities.application-record', [$group, $activity, $guest]))
        ->assertOk()->assertJsonPath('onsite_available', true)->assertJsonPath('milestones.0.onsite.kills', 2);
});

it('restricts applicant records to the matching activity and moderators', function () {
    [$owner, $group, $activity, $application] = applicantRecordSetup();
    $url = route('groups.dashboard.activities.application-record', [$group, $activity, $application]);
    $this->actingAs($application->user)->getJson($url)->assertForbidden();
    $otherApplication = ActivityApplication::factory()->create();
    $this->actingAs($owner)->getJson(route('groups.dashboard.activities.application-record', [$group, $activity, $otherApplication]))->assertNotFound();
});

it('does not mix changed encounter mappings or phase records with whole boss FFLogs results', function () {
    [, , $activity, $application] = applicantRecordSetup();
    applicantRecordedRun($activity, $application->selectedCharacter);
    $version = $activity->activityTypeVersion->replicate();
    $version->version = 2;
    $schema = $version->progress_schema;
    $schema['milestones'][0]['fflogs_matcher']['encounter_id'] = 999;
    $schema['milestones'][1]['fflogs_matcher'] = ['type' => 'phase', 'encounter_id' => 102, 'phase_id' => 2];
    $version->progress_schema = $schema;
    $version->save();
    $activity->update(['activity_type_version_id' => $version->id]);
    $activity->unsetRelation('activityTypeVersion');
    applicantRecordFetcher([['encounter_id' => 102, 'name' => 'Second Boss', 'kills' => 5, 'progress' => 100]]);
    $result = app(ApplicantRecordService::class)->forApplication($activity, $application);
    expect($result['milestones'][0]['onsite']['kills'])->toBe(0)
        ->and($result['milestones'][1]['onsite']['progress_percent'])->toEqual(0)
        ->and($result['milestones'][1]['fflogs'])->toBeNull()
        ->and($result['milestones'][2]['fflogs']['kills'])->toBe(5);
});

it('shows unavailable source states for an application without a resolvable character', function () {
    [, , $activity, $application] = applicantRecordSetup();
    $application->forceFill(['selected_character_id' => null, 'applicant_character_name' => null, 'applicant_world' => null])->save();
    $application->unsetRelation('selectedCharacter');
    app()->instance(CharacterZoneProgressFetcher::class, Mockery::mock(CharacterZoneProgressFetcher::class));
    $result = app(ApplicantRecordService::class)->forApplication($activity, $application);
    expect($result['onsite_available'])->toBeFalse()
        ->and($result['fflogs_status'])->toBe('identity_unavailable')
        ->and($result['milestones'][0]['onsite'])->toBeNull();
});
