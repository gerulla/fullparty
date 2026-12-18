<?php

use App\Events\ActivityManagementUpdated;
use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlotAssignment;
use App\Models\ActivityType;
use App\Models\ActivityTypeVersion;
use App\Models\AuditLog;
use App\Models\BozjaHolster;
use App\Models\Character;
use App\Models\CharacterClass;
use App\Models\Group;
use App\Models\PhantomJob;
use App\Models\RaidPosition;
use App\Models\User;
use App\Services\Groups\ActivitySlotSerializer;
use App\Support\ActivityCompositionPresets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

function createRosterAssignmentSetup(): array
{
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    Character::factory()->primary()->create([
        'user_id' => $owner->id,
    ]);

    $tankClass = CharacterClass::create([
        'name' => 'Paladin',
        'shorthand' => 'PLD',
        'role' => 'tank',
    ]);
    $healerClass = CharacterClass::create([
        'name' => 'White Mage',
        'shorthand' => 'WHM',
        'role' => 'healer',
    ]);
    $phantomKnight = PhantomJob::create([
        'name' => 'Phantom Knight',
        'max_level' => 20,
    ]);
    $phantomBard = PhantomJob::create([
        'name' => 'Phantom Bard',
        'max_level' => 20,
    ]);

    $activityType = ActivityType::factory()->create([
        'created_by_user_id' => $owner->id,
    ]);

    $version = ActivityTypeVersion::factory()->create([
        'activity_type_id' => $activityType->id,
        'published_by_user_id' => $owner->id,
        'layout_schema' => [
            'groups' => [
                [
                    'key' => 'party-a',
                    'label' => ['en' => 'Party A'],
                    'size' => 1,
                    'composition_hint_key' => 'mixed-test',
                    'composition_hints' => [
                        [
                            'position' => 1,
                            'accepts' => [
                                ['type' => 'role', 'key' => 'tank'],
                                ['type' => 'class', 'key' => 'PLD'],
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'slot_schema' => [
            [
                'key' => 'character_class',
                'label' => ['en' => 'Character Class'],
                'type' => 'single_select',
                'source' => 'character_classes',
            ],
            [
                'key' => 'phantom_job',
                'label' => ['en' => 'Phantom Job'],
                'type' => 'single_select',
                'source' => 'phantom_jobs',
            ],
        ],
        'application_schema' => [
            [
                'key' => 'character_class',
                'label' => ['en' => 'Can Play'],
                'type' => 'multi_select',
                'required' => true,
                'source' => 'character_classes',
            ],
            [
                'key' => 'phantom_job',
                'label' => ['en' => 'Phantom Job'],
                'type' => 'multi_select',
                'required' => true,
                'source' => 'phantom_jobs',
            ],
        ],
        'progress_schema' => ['milestones' => []],
        'bench_size' => 1,
        'prog_points' => [],
    ]);

    $activityType->update([
        'current_published_version_id' => $version->id,
    ]);

    $activity = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $version->id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_DRAFT,
    ]);

    $benchSlot = $activity->slots()->create([
        'group_key' => 'bench',
        'group_label' => ['en' => 'Bench'],
        'slot_key' => 'bench-slot-1',
        'slot_label' => ['en' => 'Bench 1'],
        'position_in_group' => 1,
        'sort_order' => 99,
    ]);

    $mainSlot = $activity->slots()
        ->where('group_key', '!=', 'bench')
        ->firstOrFail();

    return compact(
        'owner',
        'group',
        'activity',
        'mainSlot',
        'benchSlot',
        'tankClass',
        'healerClass',
        'phantomKnight',
        'phantomBard',
    );
}

function createApplicantForAssignment(
    Activity $activity,
    CharacterClass $characterClass,
    PhantomJob $phantomJob,
    array $applicationOverrides = [],
): array {
    $user = User::factory()->create();
    $character = Character::factory()->primary()->create([
        'user_id' => $user->id,
    ]);

    $character->classes()->attach($characterClass->id, [
        'level' => 100,
        'is_preferred' => true,
    ]);
    $character->phantomJobs()->attach($phantomJob->id, [
        'current_level' => $phantomJob->max_level,
        'is_preferred' => true,
    ]);

    $application = ActivityApplication::factory()->create(array_merge([
        'activity_id' => $activity->id,
        'user_id' => $user->id,
        'selected_character_id' => $character->id,
        'status' => ActivityApplication::STATUS_PENDING,
    ], $applicationOverrides));

    $application->load('answers');

    return compact('user', 'character', 'application');
}

function createGroupMemberCharacterForManualAssignment(Group $group): array
{
    $user = User::factory()->create();
    $group->memberships()->create([
        'user_id' => $user->id,
        'role' => 'member',
        'joined_at' => now(),
    ]);

    $character = Character::factory()->primary()->create([
        'user_id' => $user->id,
        'verified_at' => now(),
    ]);

    return compact('user', 'character');
}

it('assigns a pending application to a roster slot and creates an active assignment snapshot', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $application->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ]);

    $response->assertOk();

    $mainSlot->refresh()->load('fieldValues', 'compositionHints.characterClass');
    $application->refresh();

    expect($mainSlot->assigned_character_id)->toBe($character->id);
    expect($mainSlot->compositionHints)->toHaveCount(2)
        ->and($mainSlot->compositionHints->pluck('hint_key')->all())->toBe(['tank', 'PLD']);
    expect($application->status)->toBe(ActivityApplication::STATUS_ASSIGNED);
    expect($application->reviewed_by_user_id)->toBe($owner->id);

    expect($mainSlot->fieldValues->firstWhere('field_key', 'character_class')?->value)
        ->toMatchArray([
            'id' => $tankClass->id,
            'name' => 'Paladin',
            'role' => 'tank',
            'shorthand' => 'PLD',
        ]);
    expect($mainSlot->fieldValues->firstWhere('field_key', 'phantom_job')?->value)
        ->toMatchArray([
            'id' => $phantomKnight->id,
            'name' => 'Phantom Knight',
        ]);

    $assignment = ActivitySlotAssignment::query()
        ->where('activity_id', $activity->id)
        ->where('character_id', $character->id)
        ->whereNull('ended_at')
        ->first();

    expect($assignment)->not->toBeNull();
    expect($assignment?->application_id)->toBe($application->id);
    expect($assignment?->attendance_status)->toBe(ActivitySlotAssignment::STATUS_ASSIGNED);

    $auditLog = AuditLog::query()->where('action', 'group.activity.roster.assigned')->sole();

    expect($auditLog->actor_user_id)->toBe($owner->id)
        ->and($auditLog->metadata['selected_character_name'])->toBe($character->name)
        ->and($auditLog->metadata['application_status'])->toBe(ActivityApplication::STATUS_ASSIGNED);
});

it('preserves application roster designations when editing and moving the same character', function (string $designationColumn) {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));

    $secondMainSlot = $activity->slots()->create([
        'group_key' => $mainSlot->group_key,
        'group_label' => $mainSlot->group_label,
        'slot_key' => 'party-a-slot-2',
        'slot_label' => ['en' => 'Party A Slot 2'],
        'position_in_group' => 2,
        'sort_order' => 2,
    ]);

    $this->actingAs($owner);

    $assignmentPayload = [
        'application_id' => $application->id,
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ];

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        ...$assignmentPayload,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
    ])->assertOk();

    $mainSlot->update([$designationColumn => true]);

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        ...$assignmentPayload,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['fieldValues', 'assignments'])),
    ])->assertOk();

    expect((bool) $mainSlot->fresh()->{$designationColumn})->toBeTrue();

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $secondMainSlot->id,
    ]), [
        'application_id' => $application->id,
        'source_slot_id' => $mainSlot->id,
        'expected_slot_state_token' => activity_slot_state_token($secondMainSlot),
        'expected_source_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['fieldValues', 'assignments'])),
        'field_values' => [],
    ])->assertOk();

    expect((bool) $mainSlot->fresh()->{$designationColumn})->toBeFalse()
        ->and((bool) $secondMainSlot->fresh()->{$designationColumn})->toBeTrue()
        ->and($secondMainSlot->fresh()->assigned_character_id)->toBe($character->id);
})->with([
    'host' => ['is_host'],
    'raid leader' => ['is_raid_leader'],
    'duelist' => ['is_duelist'],
    'trapper' => ['is_trapper'],
    'darter' => ['is_darter'],
]);

it('clears application review warnings when a moderator rechecks an assigned application', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight, [
        'status' => ActivityApplication::STATUS_ASSIGNED,
    ]));

    $mainSlot->update([
        'assigned_character_id' => $character->id,
        'assigned_by_user_id' => $owner->id,
        'application_review_required_application_id' => $application->id,
        'application_review_required_at' => now(),
    ]);

    ActivitySlotAssignment::query()->create([
        'activity_id' => $activity->id,
        'group_id' => $group->id,
        'activity_slot_id' => $mainSlot->id,
        'character_id' => $character->id,
        'application_id' => $application->id,
        'assignment_source' => ActivitySlotAssignment::SOURCE_APPLICATION,
        'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
        'assigned_at' => now(),
        'assigned_by_user_id' => $owner->id,
    ]);

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $application->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['fieldValues', 'assignments'])),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('slot.application_review_required', false)
        ->assertJsonPath('slot.application_review_required_application_id', null);

    expect($mainSlot->fresh()->assigned_character_id)->toBe($character->id)
        ->and($mainSlot->fresh()->application_review_required_application_id)->toBeNull()
        ->and($mainSlot->fresh()->application_review_required_at)->toBeNull()
        ->and($application->fresh()->status)->toBe(ActivityApplication::STATUS_ASSIGNED);
});

it('lets moderators clear application review warnings without changing the assigned slot', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight, [
        'status' => ActivityApplication::STATUS_ASSIGNED,
    ]));

    $mainSlot->update([
        'assigned_character_id' => $character->id,
        'assigned_by_user_id' => $owner->id,
        'application_review_required_application_id' => $application->id,
        'application_review_required_at' => now(),
    ]);

    ActivitySlotAssignment::query()->create([
        'activity_id' => $activity->id,
        'group_id' => $group->id,
        'activity_slot_id' => $mainSlot->id,
        'character_id' => $character->id,
        'application_id' => $application->id,
        'assignment_source' => ActivitySlotAssignment::SOURCE_APPLICATION,
        'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
        'assigned_at' => now(),
        'assigned_by_user_id' => $owner->id,
    ]);

    Event::fake([ActivityManagementUpdated::class]);

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-application-review-warnings.clear', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['fieldValues', 'assignments'])),
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('slot.assigned_character_id', $character->id)
        ->assertJsonPath('slot.application_review_required', false)
        ->assertJsonPath('application_status', ActivityApplication::STATUS_ASSIGNED)
        ->assertJsonPath('queue_application_remove_ids', []);

    expect($mainSlot->fresh()->assigned_character_id)->toBe($character->id)
        ->and($mainSlot->fresh()->application_review_required_application_id)->toBeNull()
        ->and($mainSlot->fresh()->application_review_required_at)->toBeNull()
        ->and($application->fresh()->status)->toBe(ActivityApplication::STATUS_ASSIGNED)
        ->and($application->fresh()->reviewed_by_user_id)->toBe($owner->id)
        ->and($application->fresh()->reviewed_at)->not->toBeNull();

    Event::assertDispatched(
        ActivityManagementUpdated::class,
        fn (ActivityManagementUpdated $event): bool => $event->patch['updated_slots'][0]['id'] === $mainSlot->id
            && $event->patch['updated_slots'][0]['application_review_required'] === false
            && $event->patch['queue_application_remove_ids'] === [],
    );
});

it('returns edited bench applications to bench status when clearing the warning', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight, [
        'status' => ActivityApplication::STATUS_ON_BENCH,
    ]));

    $benchSlot->update([
        'assigned_character_id' => $character->id,
        'assigned_by_user_id' => $owner->id,
        'application_review_required_application_id' => $application->id,
        'application_review_required_at' => now(),
    ]);

    ActivitySlotAssignment::query()->create([
        'activity_id' => $activity->id,
        'group_id' => $group->id,
        'activity_slot_id' => $benchSlot->id,
        'character_id' => $character->id,
        'application_id' => $application->id,
        'assignment_source' => ActivitySlotAssignment::SOURCE_APPLICATION,
        'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
        'assigned_at' => now(),
        'assigned_by_user_id' => $owner->id,
    ]);

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-application-review-warnings.clear', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $benchSlot->id,
    ]), [
        'expected_slot_state_token' => activity_slot_state_token($benchSlot->fresh(['fieldValues', 'assignments'])),
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('application_status', ActivityApplication::STATUS_ON_BENCH);

    expect($benchSlot->fresh()->assigned_character_id)->toBe($character->id)
        ->and($benchSlot->fresh()->application_review_required_application_id)->toBeNull()
        ->and($application->fresh()->status)->toBe(ActivityApplication::STATUS_ON_BENCH);
});

it('does not clear application review warnings when the edited application changed character', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight, [
        'status' => ActivityApplication::STATUS_ASSIGNED,
    ]));

    $replacementCharacter = Character::factory()->primary()->create([
        'user_id' => $user->id,
    ]);
    $application->update([
        'selected_character_id' => $replacementCharacter->id,
    ]);
    $mainSlot->update([
        'assigned_character_id' => $character->id,
        'assigned_by_user_id' => $owner->id,
        'application_review_required_application_id' => $application->id,
        'application_review_required_at' => now(),
    ]);

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-application-review-warnings.clear', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['fieldValues', 'assignments'])),
    ]);

    $response->assertUnprocessable();

    expect($mainSlot->fresh()->assigned_character_id)->toBe($character->id)
        ->and($mainSlot->fresh()->application_review_required_application_id)->toBe($application->id)
        ->and($application->fresh()->status)->toBe(ActivityApplication::STATUS_ASSIGNED);
});

it('reassigns a reviewed application after the applicant changes character', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight, [
        'status' => ActivityApplication::STATUS_ASSIGNED,
    ]));

    $replacementCharacter = Character::factory()->primary()->create([
        'user_id' => $user->id,
    ]);
    $replacementCharacter->classes()->attach($tankClass->id, [
        'level' => 100,
        'is_preferred' => true,
    ]);
    $replacementCharacter->phantomJobs()->attach($phantomKnight->id, [
        'current_level' => $phantomKnight->max_level,
        'is_preferred' => true,
    ]);

    $mainSlot->update([
        'assigned_character_id' => $character->id,
        'assigned_by_user_id' => $owner->id,
        'application_review_required_application_id' => $application->id,
        'application_review_required_at' => now(),
    ]);

    $originalAssignment = ActivitySlotAssignment::query()->create([
        'activity_id' => $activity->id,
        'group_id' => $group->id,
        'activity_slot_id' => $mainSlot->id,
        'character_id' => $character->id,
        'application_id' => $application->id,
        'assignment_source' => ActivitySlotAssignment::SOURCE_APPLICATION,
        'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
        'assigned_at' => now(),
        'assigned_by_user_id' => $owner->id,
    ]);

    $application->update([
        'selected_character_id' => $replacementCharacter->id,
    ]);

    $response = $this->actingAs($owner)->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $application->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['fieldValues', 'assignments'])),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('slot.assigned_character_id', $replacementCharacter->id)
        ->assertJsonPath('slot.application_review_required', false)
        ->assertJsonPath('pending_application_count', 0)
        ->assertJsonPath('queue_application_remove_ids', []);

    expect($mainSlot->fresh()->assigned_character_id)->toBe($replacementCharacter->id)
        ->and($application->fresh()->status)->toBe(ActivityApplication::STATUS_ASSIGNED)
        ->and($originalAssignment->fresh()->ended_at)->not->toBeNull()
        ->and(ActivitySlotAssignment::query()
            ->where('activity_id', $activity->id)
            ->where('application_id', $application->id)
            ->where('character_id', $replacementCharacter->id)
            ->whereNull('ended_at')
            ->exists())->toBeTrue();
});

it('releases flagged assigned slots when a moderator declines an edited application', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight, [
        'status' => ActivityApplication::STATUS_ASSIGNED,
    ]));

    $mainSlot->update([
        'assigned_character_id' => $character->id,
        'assigned_by_user_id' => $owner->id,
        'application_review_required_application_id' => $application->id,
        'application_review_required_at' => now(),
    ]);

    ActivitySlotAssignment::query()->create([
        'activity_id' => $activity->id,
        'group_id' => $group->id,
        'activity_slot_id' => $mainSlot->id,
        'character_id' => $character->id,
        'application_id' => $application->id,
        'assignment_source' => ActivitySlotAssignment::SOURCE_APPLICATION,
        'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
        'assigned_at' => now(),
        'assigned_by_user_id' => $owner->id,
    ]);

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.application-declines.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'application' => $application->id,
    ]), [
        'reason' => 'Changed application no longer fits.',
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('application.status', ActivityApplication::STATUS_DECLINED);

    expect($mainSlot->fresh()->assigned_character_id)->toBeNull()
        ->and($mainSlot->fresh()->application_review_required_application_id)->toBeNull()
        ->and($mainSlot->fresh()->application_review_required_at)->toBeNull()
        ->and($application->fresh()->status)->toBe(ActivityApplication::STATUS_DECLINED);
});

it('lets moderators swap a party composition preset without changing assignments', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    Character::factory()->primary()->create([
        'user_id' => $owner->id,
    ]);

    $activityType = ActivityType::factory()->create([
        'created_by_user_id' => $owner->id,
    ]);
    $version = ActivityTypeVersion::factory()->create([
        'activity_type_id' => $activityType->id,
        'published_by_user_id' => $owner->id,
        'layout_schema' => [
            'groups' => [
                [
                    'key' => 'party-a',
                    'label' => ['en' => 'Party A'],
                    'size' => 4,
                    'composition_hint_key' => 'thdd',
                    'composition_hints' => ActivityCompositionPresets::compositionHintsForKey('thdd'),
                ],
            ],
        ],
        'slot_schema' => [],
        'application_schema' => [],
        'progress_schema' => ['milestones' => []],
        'bench_size' => 0,
        'prog_points' => [],
    ]);
    $activityType->update([
        'current_published_version_id' => $version->id,
    ]);

    $activity = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $version->id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_DRAFT,
    ]);
    $assignedCharacter = Character::factory()->primary()->create([
        'user_id' => $owner->id,
    ]);
    $firstSlot = $activity->slots()->where('position_in_group', 1)->firstOrFail();
    $firstSlot->update([
        'assigned_character_id' => $assignedCharacter->id,
        'assigned_by_user_id' => $owner->id,
    ]);

    Event::fake([ActivityManagementUpdated::class]);

    $this->actingAs($owner)
        ->postJson(route('groups.dashboard.activities.slot-group-composition-presets.store', [
            'group' => $group->slug,
            'activity' => $activity->id,
        ]), [
            'group_key' => 'party-a',
            'composition_preset_key' => 'dddd',
        ])
        ->assertOk()
        ->assertJsonCount(4, 'slots')
        ->assertJsonPath('slots.0.assigned_character_id', $assignedCharacter->id);

    Event::assertDispatched(ActivityManagementUpdated::class, fn (ActivityManagementUpdated $event): bool => (
        ! isset($event->patch['updated_slots'])
        && count($event->patch['updated_slot_composition_hints'] ?? []) === 4
    ));

    $slots = $activity->slots()
        ->where('group_key', 'party-a')
        ->with('compositionHints')
        ->orderBy('position_in_group')
        ->get();

    expect($slots->pluck('compositionHints.0.role_key')->all())->toBe(['dps', 'dps', 'dps', 'dps'])
        ->and($firstSlot->fresh()->assigned_character_id)->toBe($assignedCharacter->id);
});

it('lets moderators apply a party composition to other compatible parties without changing assignments', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    Character::factory()->primary()->create([
        'user_id' => $owner->id,
    ]);
    CharacterClass::create([
        'name' => 'Paladin',
        'shorthand' => 'PLD',
        'role' => 'tank',
    ]);

    $activityType = ActivityType::factory()->create([
        'created_by_user_id' => $owner->id,
    ]);
    $version = ActivityTypeVersion::factory()->create([
        'activity_type_id' => $activityType->id,
        'published_by_user_id' => $owner->id,
        'layout_schema' => [
            'groups' => [
                [
                    'key' => 'party-a',
                    'label' => ['en' => 'Party A'],
                    'size' => 4,
                    'composition_hint_key' => 'custom-source',
                    'composition_hints' => [
                        [
                            'position' => 1,
                            'accepts' => [
                                ['type' => 'role', 'key' => 'tank'],
                                ['type' => 'class', 'key' => 'PLD'],
                            ],
                        ],
                        [
                            'position' => 2,
                            'accepts' => [
                                ['type' => 'role', 'key' => 'healer'],
                            ],
                        ],
                        [
                            'position' => 3,
                            'accepts' => [
                                ['type' => 'role', 'key' => 'dps'],
                            ],
                        ],
                        [
                            'position' => 4,
                            'accepts' => [
                                ['type' => 'role', 'key' => 'dps'],
                            ],
                        ],
                    ],
                ],
                [
                    'key' => 'party-b',
                    'label' => ['en' => 'Party B'],
                    'size' => 4,
                    'composition_hint_key' => 'dddd',
                    'composition_hints' => ActivityCompositionPresets::compositionHintsForKey('dddd'),
                ],
                [
                    'key' => 'party-c',
                    'label' => ['en' => 'Party C'],
                    'size' => 4,
                    'composition_hint_key' => 'tddd',
                    'composition_hints' => ActivityCompositionPresets::compositionHintsForKey('tddd'),
                ],
                [
                    'key' => 'party-d',
                    'label' => ['en' => 'Party D'],
                    'size' => 8,
                    'composition_hint_key' => 'tthhdddd',
                    'composition_hints' => ActivityCompositionPresets::compositionHintsForKey('tthhdddd'),
                ],
            ],
        ],
        'slot_schema' => [],
        'application_schema' => [],
        'progress_schema' => ['milestones' => []],
        'bench_size' => 0,
        'prog_points' => [],
    ]);
    $activityType->update([
        'current_published_version_id' => $version->id,
    ]);

    $activity = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $version->id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_DRAFT,
    ]);
    $assignedCharacter = Character::factory()->primary()->create([
        'user_id' => $owner->id,
    ]);
    $assignedSlot = $activity->slots()
        ->where('group_key', 'party-b')
        ->where('position_in_group', 1)
        ->firstOrFail();
    $assignedSlot->update([
        'assigned_character_id' => $assignedCharacter->id,
        'assigned_by_user_id' => $owner->id,
    ]);

    Event::fake([ActivityManagementUpdated::class]);

    $this->actingAs($owner)
        ->postJson(route('groups.dashboard.activities.slot-group-composition-presets.apply-to-all', [
            'group' => $group->slug,
            'activity' => $activity->id,
        ]), [
            'source_group_key' => 'party-a',
        ])
        ->assertOk()
        ->assertJsonCount(8, 'slots')
        ->assertJsonPath('slots.0.assigned_character_id', $assignedCharacter->id);

    Event::assertDispatched(ActivityManagementUpdated::class, fn (ActivityManagementUpdated $event): bool => (
        ! isset($event->patch['updated_slots'])
        && count($event->patch['updated_slot_composition_hints'] ?? []) === 8
    ));

    $sourceHintsByPosition = $activity->slots()
        ->where('group_key', 'party-a')
        ->with('compositionHints')
        ->orderBy('position_in_group')
        ->get()
        ->mapWithKeys(fn ($slot): array => [
            $slot->position_in_group => $slot->compositionHints
                ->map(fn ($hint): array => $hint->only(['hint_type', 'hint_key', 'role_key', 'character_class_id', 'sort_order']))
                ->values()
                ->all(),
        ]);

    $activity->slots()
        ->whereIn('group_key', ['party-b', 'party-c'])
        ->with('compositionHints')
        ->orderBy('group_key')
        ->orderBy('position_in_group')
        ->get()
        ->each(function ($slot) use ($sourceHintsByPosition): void {
            expect($slot->compositionHints
                ->map(fn ($hint): array => $hint->only(['hint_type', 'hint_key', 'role_key', 'character_class_id', 'sort_order']))
                ->values()
                ->all())->toBe($sourceHintsByPosition->get($slot->position_in_group));
        });

    $fullPartyFirstSlot = $activity->slots()
        ->where('group_key', 'party-d')
        ->where('position_in_group', 1)
        ->with('compositionHints')
        ->firstOrFail();

    expect($fullPartyFirstSlot->compositionHints->pluck('role_key')->all())->toBe(['tank'])
        ->and($assignedSlot->fresh()->assigned_character_id)->toBe($assignedCharacter->id);
});

it('lets moderators customize empty slot composition hints without changing assignments', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    Character::factory()->primary()->create([
        'user_id' => $owner->id,
    ]);
    CharacterClass::create([
        'name' => 'Paladin',
        'shorthand' => 'PLD',
        'role' => 'tank',
    ]);
    CharacterClass::create([
        'name' => 'Samurai',
        'shorthand' => 'SAM',
        'role' => 'melee dps',
    ]);

    $activityType = ActivityType::factory()->create([
        'created_by_user_id' => $owner->id,
    ]);
    $version = ActivityTypeVersion::factory()->create([
        'activity_type_id' => $activityType->id,
        'published_by_user_id' => $owner->id,
        'layout_schema' => [
            'groups' => [
                [
                    'key' => 'party-a',
                    'label' => ['en' => 'Party A'],
                    'size' => 4,
                    'composition_hint_key' => 'thdd',
                    'composition_hints' => ActivityCompositionPresets::compositionHintsForKey('thdd'),
                ],
            ],
        ],
        'slot_schema' => [],
        'application_schema' => [],
        'progress_schema' => ['milestones' => []],
        'bench_size' => 0,
        'prog_points' => [],
    ]);
    $activityType->update([
        'current_published_version_id' => $version->id,
    ]);

    $activity = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $version->id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_DRAFT,
    ]);
    $slot = $activity->slots()
        ->where('group_key', 'party-a')
        ->where('position_in_group', 1)
        ->firstOrFail();

    Event::fake([ActivityManagementUpdated::class]);

    $this->actingAs($owner)
        ->postJson(route('groups.dashboard.activities.slot-composition-hints.update', [
            'group' => $group->slug,
            'activity' => $activity->id,
            'slot' => $slot->id,
        ]), [
            'composition_hints' => [
                ['type' => 'role', 'key' => 'tank'],
                ['type' => 'role', 'key' => 'healer'],
            ],
        ])
        ->assertOk()
        ->assertJsonCount(1, 'slots')
        ->assertJsonPath('slots.0.composition_hints.0.key', 'tank')
        ->assertJsonPath('slots.0.composition_hints.1.key', 'healer');

    Event::assertDispatched(ActivityManagementUpdated::class, fn (ActivityManagementUpdated $event): bool => (
        ! isset($event->patch['updated_slots'])
        && count($event->patch['updated_slot_composition_hints'] ?? []) === 1
    ));

    $this->actingAs($owner)
        ->postJson(route('groups.dashboard.activities.slot-composition-hints.update', [
            'group' => $group->slug,
            'activity' => $activity->id,
            'slot' => $slot->id,
        ]), [
            'composition_hints' => [
                ['type' => 'class', 'key' => 'PLD'],
                ['type' => 'class', 'key' => 'SAM'],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('slots.0.composition_hints.0.type', 'class')
        ->assertJsonPath('slots.0.composition_hints.0.key', 'PLD')
        ->assertJsonPath('slots.0.composition_hints.1.key', 'SAM');

    $slot->refresh()->load('compositionHints.characterClass');

    expect($slot->compositionHints->pluck('hint_type')->all())->toBe(['class', 'class'])
        ->and($slot->compositionHints->pluck('hint_key')->all())->toBe(['PLD', 'SAM'])
        ->and($slot->compositionHints->pluck('role_key')->all())->toBe(['tank', 'dps'])
        ->and($slot->compositionHints->pluck('characterClass.shorthand')->all())->toBe(['PLD', 'SAM'])
        ->and($slot->assigned_character_id)->toBeNull();
});

it('rejects composition hint changes on assigned slots', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    Character::factory()->primary()->create([
        'user_id' => $owner->id,
    ]);

    $activityType = ActivityType::factory()->create([
        'created_by_user_id' => $owner->id,
    ]);
    $version = ActivityTypeVersion::factory()->create([
        'activity_type_id' => $activityType->id,
        'published_by_user_id' => $owner->id,
        'layout_schema' => [
            'groups' => [
                [
                    'key' => 'party-a',
                    'label' => ['en' => 'Party A'],
                    'size' => 4,
                    'composition_hint_key' => 'thdd',
                    'composition_hints' => ActivityCompositionPresets::compositionHintsForKey('thdd'),
                ],
            ],
        ],
        'slot_schema' => [],
        'application_schema' => [],
        'progress_schema' => ['milestones' => []],
        'bench_size' => 0,
        'prog_points' => [],
    ]);
    $activityType->update([
        'current_published_version_id' => $version->id,
    ]);

    $activity = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $version->id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_DRAFT,
    ]);
    $assignedCharacter = Character::factory()->primary()->create([
        'user_id' => $owner->id,
    ]);
    $slot = $activity->slots()
        ->where('group_key', 'party-a')
        ->where('position_in_group', 1)
        ->firstOrFail();
    $slot->update([
        'assigned_character_id' => $assignedCharacter->id,
        'assigned_by_user_id' => $owner->id,
    ]);

    $this->actingAs($owner)
        ->postJson(route('groups.dashboard.activities.slot-composition-hints.update', [
            'group' => $group->slug,
            'activity' => $activity->id,
            'slot' => $slot->id,
        ]), [
            'composition_hints' => [
                ['type' => 'role', 'key' => 'dps'],
            ],
        ])
        ->assertUnprocessable();

    $slot->refresh()->load('compositionHints');

    expect($slot->compositionHints->pluck('role_key')->all())->toBe(['tank'])
        ->and($slot->assigned_character_id)->toBe($assignedCharacter->id);
});

it('rejects stale slot assignment writes when another moderator changed the slot first', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));

    $staleToken = activity_slot_state_token($mainSlot->fresh());
    $replacement = createApplicantForAssignment($activity, $healerClass, $phantomBard);

    $this->actingAs($owner);

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $application->id,
        'expected_slot_state_token' => $staleToken,
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ])->assertOk();

    $response = $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $replacement['application']->id,
        'expected_slot_state_token' => $staleToken,
        'field_values' => [
            'character_class' => (string) $healerClass->id,
            'phantom_job' => (string) $phantomBard->id,
        ],
    ]);

    $response
        ->assertStatus(409)
        ->assertJsonPath('message', 'This slot changed while you were editing it. Refresh and try again.');

    expect($mainSlot->fresh()->assigned_character_id)->toBe($character->id)
        ->and($replacement['application']->fresh()->status)->toBe(ActivityApplication::STATUS_PENDING);
});

it('broadcasts a management patch when a pending applicant is assigned from the queue', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));

    Event::fake([ActivityManagementUpdated::class]);

    $this->actingAs($owner)
        ->postJson(route('groups.dashboard.activities.slot-assignments.store', [
            'group' => $group->slug,
            'activity' => $activity->id,
            'slot' => $mainSlot->id,
        ]), [
            'application_id' => $application->id,
            'expected_slot_state_token' => activity_slot_state_token($mainSlot),
            'field_values' => [
                'character_class' => (string) $tankClass->id,
                'phantom_job' => (string) $phantomKnight->id,
            ],
        ])
        ->assertOk()
        ->assertJsonPath('pending_application_count', 0)
        ->assertJsonPath('queue_application_remove_ids.0', $application->id);

    Event::assertDispatched(ActivityManagementUpdated::class, function (ActivityManagementUpdated $event) use ($activity, $group, $application) {
        return $event->activityId === $activity->id
            && $event->groupId === $group->id
            && ($event->patch['pending_application_count'] ?? null) === 0
            && ($event->patch['queue_application_remove_ids'] ?? []) === [$application->id]
            && count($event->patch['updated_slots'] ?? []) === 1;
    });
});

it('assigns applications to bench slots without requiring slot field selections', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $benchSlot->id,
    ]), [
        'application_id' => $application->id,
        'expected_slot_state_token' => activity_slot_state_token($benchSlot),
    ]);

    $response->assertOk();

    $benchSlot->refresh();
    $application->refresh();

    expect($benchSlot->assigned_character_id)->toBe($character->id);
    expect($application->status)->toBe(ActivityApplication::STATUS_ON_BENCH);

    $assignment = ActivitySlotAssignment::query()
        ->where('activity_id', $activity->id)
        ->where('character_id', $character->id)
        ->whereNull('ended_at')
        ->first();

    expect($assignment)->not->toBeNull();
    expect($assignment?->field_values_snapshot)->toBe([]);
});

it('rejects slot field selections that are not present in the application answers', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $application->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => [
            'character_class' => (string) $healerClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ]);

    $response
        ->assertStatus(422)
        ->assertJsonValidationErrors(['field_values.character_class']);

    expect($mainSlot->fresh()->assigned_character_id)->toBeNull();
    expect($application->fresh()->status)->toBe(ActivityApplication::STATUS_PENDING);
});

it('lets moderators ignore class and phantom job application choices when the character has them available', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));

    $character->classes()->attach($healerClass->id, [
        'level' => 100,
        'is_preferred' => false,
    ]);
    $character->phantomJobs()->attach($phantomBard->id, [
        'current_level' => 3,
        'is_preferred' => false,
    ]);

    $this->actingAs($owner);

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $application->id,
        'ignore_application_choices' => true,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => [
            'character_class' => (string) $healerClass->id,
            'phantom_job' => (string) $phantomBard->id,
        ],
    ])->assertOk();

    $mainSlot->refresh()->load('fieldValues');

    expect($mainSlot->fieldValues->firstWhere('field_key', 'character_class')?->value)
        ->toMatchArray(['id' => $healerClass->id, 'name' => 'White Mage'])
        ->and($mainSlot->fieldValues->firstWhere('field_key', 'phantom_job')?->value)
        ->toMatchArray(['id' => $phantomBard->id, 'name' => 'Phantom Bard'])
        ->and(AuditLog::query()->where('action', 'group.activity.roster.assigned')->sole()->metadata['application_choices_ignored'])
        ->toBeTrue();
});

it('allows known website options when ignoring choices without any character job progress', function (bool $hasRefreshTimestamp) {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));
    $character->classes()->detach();
    $character->phantomJobs()->detach();
    $character->update(['lodestone_refreshed_at' => $hasRefreshTimestamp ? now() : null]);

    $this->actingAs($owner)->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug, 'activity' => $activity->id, 'slot' => $mainSlot->id,
    ]), [
        'application_id' => $application->id,
        'ignore_application_choices' => true,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => [
            'character_class' => (string) $healerClass->id,
            'phantom_job' => (string) $phantomBard->id,
        ],
    ])->assertOk();

    $mainSlot->refresh()->load('fieldValues');
    expect($mainSlot->assigned_character_id)->toBe($character->id)
        ->and($mainSlot->fieldValues->firstWhere('field_key', 'character_class')->value['id'])->toBe($healerClass->id)
        ->and($mainSlot->fieldValues->firstWhere('field_key', 'phantom_job')->value['id'])->toBe($phantomBard->id)
        ->and($character->classes()->count())->toBe(0)
        ->and($character->phantomJobs()->count())->toBe(0)
        ->and(AuditLog::query()->where('action', 'group.activity.roster.assigned')->sole()->metadata['application_choices_ignored'])->toBeTrue();
})->with([false, true]);

it('keeps application and catalog validation when character job progress is missing', function (bool $ignore, string $invalidField) {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));
    $character->classes()->detach();
    $character->phantomJobs()->detach();
    $values = ['character_class' => (string) $healerClass->id, 'phantom_job' => (string) $phantomBard->id];
    if ($ignore) {
        $values[$invalidField] = '999999';
    }

    $this->actingAs($owner)->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug, 'activity' => $activity->id, 'slot' => $mainSlot->id,
    ]), [
        'application_id' => $application->id,
        'ignore_application_choices' => $ignore,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => $values,
    ])->assertUnprocessable()->assertJsonValidationErrors('field_values.'.$invalidField);
    expect($mainSlot->fresh()->assigned_character_id)->toBeNull()
        ->and($application->fresh()->status)->toBe(ActivityApplication::STATUS_PENDING);
})->with([[false, 'character_class'], [true, 'character_class'], [true, 'phantom_job']]);

it('falls back per category for all-zero progress without bypassing the other categories known levels', function (string $missingSource, bool $invalidKnownChoice) {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));
    $character->classes()->attach($healerClass->id, ['level' => 0]);
    $character->phantomJobs()->attach($phantomBard->id, ['current_level' => 0]);
    if ($missingSource === 'classes') {
        $character->classes()->updateExistingPivot($tankClass->id, ['level' => 0]);
        $values = ['character_class' => (string) $healerClass->id,
            'phantom_job' => (string) ($invalidKnownChoice ? $phantomBard->id : $phantomKnight->id)];
    } else {
        $character->phantomJobs()->updateExistingPivot($phantomKnight->id, ['current_level' => 0]);
        $values = ['character_class' => (string) ($invalidKnownChoice ? $healerClass->id : $tankClass->id),
            'phantom_job' => (string) $phantomBard->id];
    }

    $response = $this->actingAs($owner)->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug, 'activity' => $activity->id, 'slot' => $mainSlot->id,
    ]), [
        'application_id' => $application->id,
        'ignore_application_choices' => true,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => $values,
    ]);
    if ($invalidKnownChoice) {
        $response->assertUnprocessable()->assertJsonValidationErrors('field_values.'.($missingSource === 'classes' ? 'phantom_job' : 'character_class'));
        expect($mainSlot->fresh()->assigned_character_id)->toBeNull();
    } else {
        $response->assertOk();
        expect($mainSlot->fresh()->assigned_character_id)->toBe($character->id);
    }
})->with(['classes', 'phantomJobs'])->with([false, true]);

it('does not let ignored application choices assign jobs unavailable to the character', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));

    $character->classes()->attach($healerClass->id, [
        'level' => 0,
        'is_preferred' => false,
    ]);

    $this->actingAs($owner);

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $application->id,
        'ignore_application_choices' => true,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => [
            'character_class' => (string) $healerClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['field_values.character_class']);

    expect($mainSlot->fresh()->assigned_character_id)->toBeNull()
        ->and($application->fresh()->status)->toBe(ActivityApplication::STATUS_PENDING);
});

it('lets moderators ignore raid position application choices when assigning from applications', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));

    RaidPosition::query()->create([
        'key' => 'mt',
        'name' => 'Main Tank',
        'sort_order' => 1,
        'is_active' => true,
    ]);
    RaidPosition::query()->create([
        'key' => 'ot',
        'name' => 'Off Tank',
        'sort_order' => 2,
        'is_active' => true,
    ]);

    $version = ActivityTypeVersion::query()->findOrFail($activity->activity_type_version_id);
    $version->update([
        'slot_schema' => [
            ...$version->slot_schema,
            [
                'key' => 'raid_position',
                'label' => ['en' => 'Raid Position'],
                'type' => 'single_select',
                'source' => 'raid_positions',
            ],
        ],
        'application_schema' => [
            ...$version->application_schema,
            [
                'key' => 'preferred_raid_positions',
                'label' => ['en' => 'Preferred Raid Positions'],
                'type' => 'multi_select',
                'source' => 'raid_positions',
            ],
        ],
    ]);

    $mainSlot->fieldValues()->create([
        'field_key' => 'raid_position',
        'field_label' => ['en' => 'Raid Position'],
        'field_type' => 'single_select',
        'source' => 'raid_positions',
        'value' => null,
    ]);
    $application->answers()->create([
        'question_key' => 'preferred_raid_positions',
        'question_label' => ['en' => 'Preferred Raid Positions'],
        'question_type' => 'multi_select',
        'source' => 'raid_positions',
        'value' => ['mt'],
    ]);

    $this->actingAs($owner);

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $application->id,
        'ignore_application_choices' => true,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['fieldValues', 'assignments'])),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
            'raid_position' => 'ot',
        ],
    ])->assertOk();

    $mainSlot->refresh()->load('fieldValues');

    expect($mainSlot->fieldValues->firstWhere('field_key', 'raid_position')?->value)
        ->toMatchArray([
            'key' => 'ot',
            'label' => ['en' => 'Off Tank'],
        ]);
});

it('treats an application any option as all concrete static slot options', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));

    $slotRaidPositionOptions = [
        ['key' => 'mt', 'label' => ['en' => 'Main Tank']],
        ['key' => 'ot', 'label' => ['en' => 'Off Tank']],
    ];
    $version = ActivityTypeVersion::query()->findOrFail($activity->activity_type_version_id);

    $version->update([
        'slot_schema' => [
            ...$version->slot_schema,
            [
                'key' => 'raid_position',
                'label' => ['en' => 'Raid Position'],
                'type' => 'single_select',
                'source' => 'static_options',
                'options' => $slotRaidPositionOptions,
            ],
        ],
        'application_schema' => [
            ...$version->application_schema,
            [
                'key' => 'preferred_raid_positions',
                'label' => ['en' => 'Preferred Raid Positions'],
                'type' => 'multi_select',
                'source' => 'static_options',
                'options' => $slotRaidPositionOptions,
                'accepts_any' => true,
                'any_label' => ['en' => 'Put Me Anywhere Coach'],
            ],
        ],
    ]);

    $mainSlot->fieldValues()->create([
        'field_key' => 'raid_position',
        'field_label' => ['en' => 'Raid Position'],
        'field_type' => 'single_select',
        'source' => 'static_options',
        'value' => null,
    ]);
    $application->answers()->create([
        'question_key' => 'preferred_raid_positions',
        'question_label' => ['en' => 'Preferred Raid Positions'],
        'question_type' => 'multi_select',
        'source' => 'static_options',
        'value' => ['any'],
    ]);

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $application->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['fieldValues', 'assignments'])),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
            'raid_position' => 'ot',
        ],
    ]);

    $response->assertOk();

    $mainSlot->refresh()->load('fieldValues');

    expect($mainSlot->fieldValues->firstWhere('field_key', 'raid_position')?->value)
        ->toMatchArray([
            'key' => 'ot',
            'label' => ['en' => 'Off Tank'],
        ]);
});

it('returns the displaced application to pending when replacing a filled roster slot', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));
    $occupant = compact('user', 'character', 'application');
    extract(createApplicantForAssignment($activity, $healerClass, $phantomBard));
    $replacement = compact('user', 'character', 'application');

    $this->actingAs($owner);

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $occupant['application']->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ])->assertOk();

    $response = $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $replacement['application']->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['activity.slotAssignments', 'fieldValues', 'assignments'])),
        'field_values' => [
            'character_class' => (string) $healerClass->id,
            'phantom_job' => (string) $phantomBard->id,
        ],
    ]);

    $response->assertOk();

    $mainSlot->refresh();
    $occupant['application']->refresh();
    $replacement['application']->refresh();

    expect($mainSlot->assigned_character_id)->toBe($replacement['character']->id);
    expect($occupant['application']->status)->toBe(ActivityApplication::STATUS_PENDING);
    expect($occupant['application']->reviewed_by_user_id)->toBeNull();
    expect($replacement['application']->status)->toBe(ActivityApplication::STATUS_ASSIGNED);

    $endedAssignment = ActivitySlotAssignment::query()
        ->where('activity_id', $activity->id)
        ->where('character_id', $occupant['character']->id)
        ->whereNotNull('ended_at')
        ->first();
    $activeReplacementAssignment = ActivitySlotAssignment::query()
        ->where('activity_id', $activity->id)
        ->where('character_id', $replacement['character']->id)
        ->whereNull('ended_at')
        ->first();

    expect($endedAssignment)->not->toBeNull();
    expect($activeReplacementAssignment)->not->toBeNull();

    $auditLog = AuditLog::query()
        ->where('action', 'group.activity.roster.replaced')
        ->latest('id')
        ->first();

    expect($auditLog)->not->toBeNull();
    expect($auditLog?->metadata['selected_character_name'])->toBe($replacement['character']->name);
    expect($auditLog?->metadata['displaced_character_name'])->toBe($occupant['character']->name);
});

it('rejects source slot reassignments when the source slot does not contain the application character', function () {
    extract(createRosterAssignmentSetup());
    $benchOccupant = createApplicantForAssignment($activity, $tankClass, $phantomKnight);
    $candidate = createApplicantForAssignment($activity, $healerClass, $phantomBard, [
        'status' => ActivityApplication::STATUS_ON_BENCH,
        'reviewed_by_user_id' => $owner->id,
        'reviewed_at' => now(),
    ]);

    $benchSlot->update([
        'assigned_character_id' => $benchOccupant['character']->id,
        'assigned_by_user_id' => $owner->id,
    ]);

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $candidate['application']->id,
        'source_slot_id' => $benchSlot->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'expected_source_slot_state_token' => activity_slot_state_token($benchSlot),
        'field_values' => [
            'character_class' => (string) $healerClass->id,
            'phantom_job' => (string) $phantomBard->id,
        ],
    ]);

    $response
        ->assertStatus(422)
        ->assertJsonValidationErrors(['source_slot_id']);

    expect($mainSlot->fresh()->assigned_character_id)->toBeNull();
    expect($benchSlot->fresh()->assigned_character_id)->toBe($benchOccupant['character']->id);
});

it('only lists the host’s own characters until a two-character search for eligible group members', function () {
    extract(createRosterAssignmentSetup());
    ['user' => $host, 'character' => $own] = createGroupMemberCharacterForManualAssignment($group);
    ['user' => $member, 'character' => $match] = createGroupMemberCharacterForManualAssignment($group);
    $group->memberships()->where('user_id', $host->id)->update(['role' => 'moderator']);
    $own->update(['name' => 'Host Main']);
    $host->update(['name' => 'Host']);
    $owner->update(['name' => 'Owner']);
    $owner->characters()->update(['name' => 'Owner Main']);
    $match->update(['name' => 'Xq Member']);
    Character::factory()->create(['name' => 'Xq Outsider']);
    Character::factory()->unverified()->create(['user_id' => $member->id, 'name' => 'Xq Unverified']);
    $reserved = Character::factory()->create(['user_id' => $member->id, 'name' => 'Xq Reserved']);
    $benchSlot->update(['assigned_character_id' => $reserved->id]);

    $url = route('groups.dashboard.activities.slot-manual-assignment-options.show', [$group, $activity, $mainSlot]);
    $this->actingAs($member)->getJson($url.'?search=xq')->assertForbidden();
    $this->actingAs($host);
    $this->getJson($url)->assertOk()->assertJsonCount(1, 'characters')->assertJsonPath('characters.0.id', $own->id);
    $this->getJson($url.'?search=x%20')->assertOk()->assertJsonCount(1, 'characters')->assertJsonPath('characters.0.id', $own->id);
    $this->getJson($url.'?search=xq')->assertOk()->assertJsonCount(1, 'characters')->assertJsonPath('characters.0.id', $match->id);
    $this->getJson($url.'?search=%25%25')->assertOk()->assertJsonCount(0, 'characters');
});

it('manually assigns a group member character to an empty slot without creating an application link', function () {
    extract(createRosterAssignmentSetup());
    extract(createGroupMemberCharacterForManualAssignment($group));

    $character->classes()->attach($tankClass->id, [
        'level' => 100,
        'is_preferred' => true,
    ]);
    $character->phantomJobs()->attach($phantomKnight->id, [
        'current_level' => $phantomKnight->max_level,
        'is_preferred' => true,
    ]);

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'character_id' => $character->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ]);

    $response->assertOk();

    $mainSlot->refresh()->load('fieldValues');

    expect($mainSlot->assigned_character_id)->toBe($character->id);

    $assignment = ActivitySlotAssignment::query()
        ->where('activity_id', $activity->id)
        ->where('character_id', $character->id)
        ->whereNull('ended_at')
        ->first();

    expect($assignment)->not->toBeNull();
    expect($assignment?->application_id)->toBeNull()
        ->and($assignment?->assignment_source)->toBe(ActivitySlotAssignment::SOURCE_MANUAL);

    $auditLog = AuditLog::query()->where('action', 'group.activity.roster.manual_assigned')->sole();

    $this->getJson(route('groups.dashboard.activities.slot-assignments.class-progress', [$group, $activity, $mainSlot]))
        ->assertOk()->assertJsonPath('application_choices', null);

    expect($auditLog->metadata['selected_character_name'])->toBe($character->name)
        ->and($auditLog->metadata['assignment_source'])->toBe(ActivitySlotAssignment::SOURCE_MANUAL);
});

it('does not allow manual assignment when the character already has an active application for the run', function () {
    extract(createRosterAssignmentSetup());
    extract(createGroupMemberCharacterForManualAssignment($group));

    ActivityApplication::factory()->create([
        'activity_id' => $activity->id,
        'user_id' => $character->user_id,
        'selected_character_id' => $character->id,
        'status' => ActivityApplication::STATUS_PENDING,
        'applicant_lodestone_id' => $character->lodestone_id,
        'applicant_character_name' => $character->name,
        'applicant_world' => $character->world,
        'applicant_datacenter' => $character->datacenter,
    ]);

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'character_id' => $character->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
    ]);

    $response
        ->assertStatus(422)
        ->assertJsonValidationErrors(['character_id']);

    expect($mainSlot->fresh()->assigned_character_id)->toBeNull();
});

it('does not allow manually reassigning a character while they are still marked missing for the run', function () {
    extract(createRosterAssignmentSetup());
    extract(createGroupMemberCharacterForManualAssignment($group));

    $character->classes()->attach($tankClass->id, [
        'level' => 100,
        'is_preferred' => true,
    ]);
    $character->phantomJobs()->attach($phantomKnight->id, [
        'current_level' => $phantomKnight->max_level,
        'is_preferred' => true,
    ]);

    $this->actingAs($owner);

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'character_id' => $character->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ])->assertOk();

    $this->postJson(route('groups.dashboard.activities.slot-missing.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['fieldValues', 'assignments'])),
    ])->assertOk();

    $response = $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'character_id' => $character->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['fieldValues', 'assignments'])),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ]);

    $response
        ->assertStatus(422)
        ->assertJsonValidationErrors(['character_id']);

    expect($mainSlot->fresh()->assigned_character_id)->toBeNull()
        ->and(ActivitySlotAssignment::query()
            ->where('activity_id', $activity->id)
            ->where('character_id', $character->id)
            ->where('attendance_status', ActivitySlotAssignment::STATUS_MISSING)
            ->count())->toBe(1);
});

it('prevents restoring missing application assignments after the applicant withdraws', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));

    $this->actingAs($owner);

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $application->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ])->assertOk();

    $mainSlot = $mainSlot->fresh(['fieldValues', 'assignments']);

    $this->postJson(route('groups.dashboard.activities.slot-missing.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
    ])->assertOk();

    $missingAssignment = ActivitySlotAssignment::query()
        ->where('application_id', $application->id)
        ->where('attendance_status', ActivitySlotAssignment::STATUS_MISSING)
        ->sole();

    $this->actingAs($user)
        ->delete(route('account.applications.destroy', $application))
        ->assertRedirect(route('account.applications'));

    expect($application->fresh()->status)->toBe(ActivityApplication::STATUS_WITHDRAWN)
        ->and($mainSlot->fresh()->assigned_character_id)->toBeNull();

    $this->actingAs($owner)
        ->getJson(route('groups.dashboard.activities.management-data', [
            'group' => $group->slug,
            'activity' => $activity->id,
        ]))
        ->assertOk()
        ->assertJsonCount(0, 'activity.missing_assignments');

    $this->postJson(route('groups.dashboard.activities.slot-missing.undo', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'assignment' => $missingAssignment->id,
    ]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['assignment'])
        ->assertJsonPath('message', 'This player cancelled their registration, so the missing entry was removed.')
        ->assertJsonPath('remove_missing_assignment_ids.0', $missingAssignment->id);

    expect($application->fresh()->status)->toBe(ActivityApplication::STATUS_WITHDRAWN);
});

it('does not allow assigning an application when the character is already in another slot', function () {
    extract(createRosterAssignmentSetup());
    extract(createGroupMemberCharacterForManualAssignment($group));

    $secondMainSlot = $activity->slots()->create([
        'group_key' => $mainSlot->group_key,
        'group_label' => $mainSlot->group_label,
        'slot_key' => 'party-a-slot-2',
        'slot_label' => ['en' => 'Party A Slot 2'],
        'position_in_group' => 2,
        'sort_order' => 2,
    ]);

    $mainSlot->update([
        'assigned_character_id' => $character->id,
        'assigned_by_user_id' => $owner->id,
    ]);

    ActivitySlotAssignment::query()->create([
        'activity_id' => $activity->id,
        'group_id' => $group->id,
        'activity_slot_id' => $mainSlot->id,
        'character_id' => $character->id,
        'application_id' => null,
        'assignment_source' => ActivitySlotAssignment::SOURCE_MANUAL,
        'field_values_snapshot' => [],
        'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
        'assigned_at' => now(),
        'assigned_by_user_id' => $owner->id,
    ]);

    $application = ActivityApplication::factory()->create([
        'activity_id' => $activity->id,
        'user_id' => $character->user_id,
        'selected_character_id' => $character->id,
        'status' => ActivityApplication::STATUS_PENDING,
        'applicant_lodestone_id' => $character->lodestone_id,
        'applicant_character_name' => $character->name,
        'applicant_world' => $character->world,
        'applicant_datacenter' => $character->datacenter,
    ]);

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $secondMainSlot->id,
    ]), [
        'application_id' => $application->id,
        'expected_slot_state_token' => activity_slot_state_token($secondMainSlot),
    ]);

    $response
        ->assertStatus(422)
        ->assertJsonValidationErrors(['application_id']);

    expect($secondMainSlot->fresh()->assigned_character_id)->toBeNull()
        ->and($application->fresh()->status)->toBe(ActivityApplication::STATUS_PENDING);
});

it('returns queue removal details when assigning a stale unavailable application', function (string $status) {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));

    $application->update([
        'status' => $status,
        'reviewed_at' => now(),
    ]);

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $application->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ]);

    $response
        ->assertStatus(422)
        ->assertJsonValidationErrors(['application_id'])
        ->assertJsonPath('message', 'This application was cancelled and has been removed from the queue.')
        ->assertJsonPath('queue_application_remove_ids.0', $application->id);

    expect($mainSlot->fresh()->assigned_character_id)->toBeNull()
        ->and($application->fresh()->status)->toBe($status);
})->with([
    'cancelled application' => [ActivityApplication::STATUS_CANCELLED],
    'withdrawn application' => [ActivityApplication::STATUS_WITHDRAWN],
]);

it('moves raid leader designations with manual reassignments between roster slots', function () {
    extract(createRosterAssignmentSetup());
    extract(createGroupMemberCharacterForManualAssignment($group));

    $secondMainSlot = $activity->slots()->create([
        'group_key' => $mainSlot->group_key,
        'group_label' => $mainSlot->group_label,
        'slot_key' => 'party-a-slot-2',
        'slot_label' => ['en' => 'Party A Slot 2'],
        'position_in_group' => 2,
        'sort_order' => 2,
    ]);

    $character->classes()->attach($tankClass->id, [
        'level' => 100,
        'is_preferred' => true,
    ]);
    $character->phantomJobs()->attach($phantomKnight->id, [
        'current_level' => $phantomKnight->max_level,
        'is_preferred' => true,
    ]);

    $this->actingAs($owner);

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'character_id' => $character->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ])->assertOk();

    $mainSlot->update([
        'is_host' => false,
        'is_raid_leader' => true,
    ]);

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $secondMainSlot->id,
    ]), [
        'character_id' => $character->id,
        'source_slot_id' => $mainSlot->id,
        'expected_slot_state_token' => activity_slot_state_token($secondMainSlot),
        'expected_source_slot_state_token' => activity_slot_state_token($mainSlot->fresh()),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ])->assertOk();

    expect($mainSlot->fresh()->is_raid_leader)->toBeFalse()
        ->and($secondMainSlot->fresh()->is_raid_leader)->toBeTrue()
        ->and($secondMainSlot->fresh()->assigned_character_id)->toBe($character->id);
});

it('allows manually assigned slots to be removed from the roster', function () {
    extract(createRosterAssignmentSetup());
    extract(createGroupMemberCharacterForManualAssignment($group));

    $character->classes()->attach($tankClass->id, [
        'level' => 100,
        'is_preferred' => true,
    ]);
    $character->phantomJobs()->attach($phantomKnight->id, [
        'current_level' => $phantomKnight->max_level,
        'is_preferred' => true,
    ]);

    $mainSlot->update([
        'assigned_character_id' => $character->id,
        'assigned_by_user_id' => $owner->id,
    ]);

    ActivitySlotAssignment::query()->create([
        'activity_id' => $activity->id,
        'group_id' => $group->id,
        'activity_slot_id' => $mainSlot->id,
        'character_id' => $character->id,
        'application_id' => null,
        'assignment_source' => ActivitySlotAssignment::SOURCE_MANUAL,
        'field_values_snapshot' => [],
        'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
        'assigned_at' => now(),
        'assigned_by_user_id' => $owner->id,
    ]);

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-unassignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
    ])->assertOk();

    $mainSlot->refresh()->load(['fieldValues']);
    $activeAssignment = ActivitySlotAssignment::query()
        ->where('activity_id', $activity->id)
        ->where('activity_slot_id', $mainSlot->id)
        ->where('character_id', $character->id)
        ->latest('assigned_at')
        ->first();
    $auditLog = AuditLog::query()->where('action', 'group.activity.roster.manual_removed')->sole();

    expect($response->json('application'))->toBeNull()
        ->and($response->json('pending_application_count'))->toBe(0)
        ->and($mainSlot->assigned_character_id)->toBeNull()
        ->and($mainSlot->assigned_by_user_id)->toBeNull()
        ->and($mainSlot->fieldValues->every(fn ($fieldValue) => $fieldValue->value === null))->toBeTrue()
        ->and($activeAssignment)->not->toBeNull()
        ->and($activeAssignment?->ended_at)->not->toBeNull()
        ->and($auditLog->metadata['character_name'] ?? null)->toBe($character->name);
});

it('allows manual assignments to use the full slot field option list', function () {
    extract(createRosterAssignmentSetup());
    extract(createGroupMemberCharacterForManualAssignment($group));

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'character_id' => $character->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => [
            'character_class' => (string) $healerClass->id,
            'phantom_job' => (string) $phantomBard->id,
        ],
    ]);

    $response->assertOk();

    $mainSlot->refresh()->load('fieldValues');

    expect($mainSlot->fieldValues->firstWhere('field_key', 'character_class')?->value)
        ->toMatchArray([
            'id' => $healerClass->id,
            'name' => 'White Mage',
            'role' => 'healer',
            'shorthand' => 'WHM',
        ]);
    expect($mainSlot->fieldValues->firstWhere('field_key', 'phantom_job')?->value)
        ->toMatchArray([
            'id' => $phantomBard->id,
            'name' => 'Phantom Bard',
        ]);
});

it('keeps tentative Phantom Jobs private until a moderator resolves the slot and publishes the roster', function () {
    extract(createRosterAssignmentSetup());
    extract(createGroupMemberCharacterForManualAssignment($group));
    $activity->activityType->update(['slug' => 'forked-tower']);
    $activity->update(['status' => Activity::STATUS_SCHEDULED]);
    $this->actingAs($owner);
    $params = [$group, $activity, $mainSlot];
    $assign = fn (array $jobs) => $this->postJson(route('groups.dashboard.activities.slot-assignments.store', $params), [
        'character_id' => $character->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh()),
        'field_values' => ['character_class' => (string) $tankClass->id, 'phantom_job' => ['tentative_phantom_jobs' => $jobs]],
    ]);

    $oracle = PhantomJob::create(['name' => 'Phantom Oracle', 'max_level' => 6]);
    $thief = PhantomJob::create(['name' => 'Phantom Thief', 'max_level' => 6]);
    $jobs = [$phantomBard->id, $phantomKnight->id, $oracle->id];
    $assign($jobs)->assertOk();
    $slot = $mainSlot->fresh();
    $serializer = app(ActivitySlotSerializer::class);
    $public = collect($serializer->serialize($slot)['field_values'])->firstWhere('source', 'phantom_jobs');
    $editor = collect($serializer->serialize($slot, forEditor: true)['field_values'])->firstWhere('source', 'phantom_jobs');
    expect($public['value'])->toBeNull()->and($public)->not->toHaveKey('tentative_phantom_jobs')
        ->and(array_column($editor['tentative_phantom_jobs'], 'id'))->toBe($jobs)
        ->and($slot->assigned_character_id)->toBe($character->id);

    $publish = route('groups.dashboard.activities.publish-roster', [$group, $activity]);
    $this->post($publish)->assertSessionHasErrors('roster');
    expect($activity->fresh()->status)->toBe(Activity::STATUS_SCHEDULED);
    $assign([...$jobs, $thief->id])->assertUnprocessable()->assertJsonValidationErrors('field_values.phantom_job');

    $resolve = fn (int $id) => $this->patchJson(route('groups.dashboard.activities.slot-assignments.reselect', $params), [
        'expected_slot_state_token' => activity_slot_state_token($slot->fresh()),
        'reselection' => 'slot', 'phantom_job_id' => $id,
    ]);
    $resolve($thief->id)->assertUnprocessable()->assertJsonValidationErrors('phantom_job_id');
    $resolve($phantomBard->id)->assertOk();
    $final = $slot->fresh()->fieldValues->firstWhere('source', 'phantom_jobs');
    expect($final->value['id'])->toBe($phantomBard->id)->and($final->tentative_phantom_jobs)->toBeNull();
    $this->post($publish)->assertSessionHasNoErrors();
    expect($activity->fresh()->status)->toBe(Activity::STATUS_ASSIGNED);
    $assign([$phantomKnight->id])->assertUnprocessable()->assertJsonValidationErrors('field_values.phantom_job');
});

it('keeps manually assigned bench moves manual even when the character has a withdrawn application history', function () {
    extract(createRosterAssignmentSetup());
    extract(createGroupMemberCharacterForManualAssignment($group));

    $character->classes()->attach($tankClass->id, [
        'level' => 100,
        'is_preferred' => true,
    ]);
    $character->phantomJobs()->attach($phantomKnight->id, [
        'current_level' => $phantomKnight->max_level,
        'is_preferred' => true,
    ]);

    ActivityApplication::factory()->create([
        'activity_id' => $activity->id,
        'user_id' => $character->user_id,
        'selected_character_id' => $character->id,
        'status' => ActivityApplication::STATUS_WITHDRAWN,
        'reviewed_at' => now(),
        'applicant_lodestone_id' => $character->lodestone_id,
        'applicant_character_name' => $character->name,
        'applicant_world' => $character->world,
        'applicant_datacenter' => $character->datacenter,
    ]);

    $this->actingAs($owner);

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'character_id' => $character->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ])->assertOk();

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $benchSlot->id,
    ]), [
        'character_id' => $character->id,
        'source_slot_id' => $mainSlot->id,
        'expected_slot_state_token' => activity_slot_state_token($benchSlot->fresh(['assignments'])),
        'expected_source_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['assignments'])),
        'field_values' => [],
    ])->assertOk();

    $benchSlot->refresh()->load(['assignments']);

    $activeBenchAssignment = ActivitySlotAssignment::query()
        ->where('activity_id', $activity->id)
        ->where('character_id', $character->id)
        ->whereNull('ended_at')
        ->latest('assigned_at')
        ->first();

    expect($benchSlot->assigned_character_id)->toBe($character->id)
        ->and($activeBenchAssignment)->not->toBeNull()
        ->and($activeBenchAssignment?->application_id)->toBeNull()
        ->and($activeBenchAssignment?->assignment_source)->toBe(ActivitySlotAssignment::SOURCE_MANUAL);

    $this->getJson(route('groups.dashboard.activities.slot-manual-assignment-options.show', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ], false).'?source_slot_id='.$benchSlot->id)
        ->assertOk()
        ->assertJsonCount(1, 'characters')
        ->assertJsonFragment([
            'id' => $character->id,
            'name' => $character->name,
        ]);

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'character_id' => $character->id,
        'source_slot_id' => $benchSlot->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['assignments'])),
        'expected_source_slot_state_token' => activity_slot_state_token($benchSlot->fresh(['assignments'])),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ])->assertOk();

    expect($mainSlot->fresh()->assigned_character_id)->toBe($character->id)
        ->and($benchSlot->fresh()->assigned_character_id)->toBeNull();
});

it('offers the destination raid positions and moves the chosen position with the assignment atomically', function () {
    extract(createRosterAssignmentSetup());
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));
    $this->actingAs($owner);

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [$group, $activity, $mainSlot]), [
        'application_id' => $application->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => ['character_class' => (string) $tankClass->id, 'phantom_job' => (string) $phantomKnight->id],
    ])->assertOk();

    $version = $activity->activityTypeVersion;
    $positionField = ['key' => 'position', 'source' => 'static_options', 'type' => 'single_select', 'label' => ['en' => 'Raid position'],
        'options' => [
            ['value' => 'mt', 'label' => ['en' => 'Main Tank']],
            ['value' => 'h1', 'label' => ['en' => 'Healer 1']],
            ['value' => 'h2', 'label' => ['en' => 'Healer 2']],
        ],
    ];
    $positionQuestion = [...$positionField, 'key' => 'preferred_position', 'type' => 'multi_select'];
    $version->update([
        'slot_schema' => [...$version->slot_schema, $positionField],
        'application_schema' => [...$version->application_schema, $positionQuestion],
    ]);
    $application->answers()->create([
        'question_key' => 'preferred_position', 'question_label' => $positionField['label'],
        'question_type' => 'multi_select', 'source' => 'static_options', 'value' => ['any'],
    ]);
    $mainSlot->fieldValues()->create(['field_key' => 'position', 'field_label' => $positionField['label'], 'source' => 'static_options', 'field_type' => 'single_select', 'value' => ['key' => 'mt', 'label' => ['en' => 'Main Tank']]]);
    $target = $activity->slots()->create(['group_key' => 'party-a', 'group_label' => ['en' => 'Party A'],
        'slot_key' => 'party-a-2', 'slot_label' => ['en' => 'Party A 2'], 'position_in_group' => 2, 'sort_order' => 2]);
    foreach ($mainSlot->fieldValues()->get() as $field) {
        $target->fieldValues()->create([...$field->only(['field_key', 'field_label', 'source', 'field_type']), 'value' => null]);
    }
    $target->compositionHints()->create(['hint_type' => 'role', 'hint_key' => 'healer', 'role_key' => 'healer', 'sort_order' => 1]);
    $data = fn () => $this->getJson(route('groups.dashboard.activities.management-data', [$group, $activity]))->assertOk()->json('activity');
    $choices = fn () => collect($data()['slots'])->firstWhere('id', $target->id)['shift_drop_positions']['keys'];
    $positions = collect($data()['slot_field_definitions'])->firstWhere('key', 'position')['options'];
    expect(collect($positions)->pluck('meta.class_role', 'key')->all())->toBe(['mt' => 'tank', 'h1' => 'healer', 'h2' => 'healer']);
    expect($choices())->toBe(['h1', 'h2']);
    $target->update(['slot_label' => ['en' => 'Healer 1']]);
    expect($choices())->toBe(['h1']);
    $url = route('groups.dashboard.activities.slot-swaps.store', [$group, $activity]);
    $progressUrl = route('groups.dashboard.activities.slot-assignments.class-progress', [$group, $activity, $mainSlot]);
    $character->classes()->attach($healerClass->id, ['level' => 0, 'is_preferred' => false]);
    $this->getJson($progressUrl)->assertOk()
        ->assertJsonPath('application_choices.character_class', $application->answers()->where('question_key', 'character_class')->sole()->value)
        ->assertJsonPath('application_choices.preferred_position', ['any'])
        ->assertJsonMissingPath('application_choices.phantom_job')
        ->assertJsonPath("classes.{$tankClass->id}.level", 100)
        ->assertJsonPath("classes.{$tankClass->id}.is_preferred", true)
        ->assertJsonPath("classes.{$healerClass->id}.level", 0);
    $tokens = ['source_slot_id' => $mainSlot->id, 'target_slot_id' => $target->id,
        'expected_source_slot_state_token' => activity_slot_state_token($mainSlot->fresh()),
        'expected_target_slot_state_token' => activity_slot_state_token($target->fresh())];

    $this->postJson($url, [...$tokens, 'raid_position' => 'h2', 'reselection' => 'slot', 'character_class_id' => $healerClass->id])->assertUnprocessable()->assertJsonValidationErrors('raid_position');
    $this->postJson($url, [...$tokens, 'raid_position' => 'h1', 'reselection' => 'slot', 'character_class_id' => $tankClass->id])->assertUnprocessable()->assertJsonValidationErrors('character_class_id');
    $this->postJson($url, [...$tokens, 'raid_position' => 'invalid', 'reselection' => 'unrestricted', 'character_class_id' => $healerClass->id])->assertUnprocessable()->assertJsonValidationErrors('raid_position');
    foreach (['slot', 'unrestricted'] as $mode) {
        $this->postJson($url, [...$tokens, 'raid_position' => 'h1', 'reselection' => $mode, 'character_class_id' => $healerClass->id])
            ->assertUnprocessable()->assertJsonValidationErrors('character_class_id');
    }
    expect($target->fresh()->assigned_character_id)->toBeNull();
    $character->classes()->updateExistingPivot($healerClass->id, ['level' => 93, 'is_preferred' => true]);
    $this->postJson($url, [...$tokens, 'raid_position' => 'h1', 'reselection' => 'slot', 'character_class_id' => $healerClass->id])->assertOk();
    $placement = $target->assignments()->whereNull('ended_at')->sole();
    expect($mainSlot->fresh()->assigned_character_id)->toBeNull()
        ->and($target->fresh()->assigned_character_id)->toBe($character->id)
        ->and($placement->application_id)->toBe($application->id)
        ->and($placement->field_values_snapshot['position'])->toBe(['key' => 'h1', 'label' => ['en' => 'Healer 1']])
        ->and($placement->field_values_snapshot['character_class']['id'])->toBe($healerClass->id)
        ->and($placement->field_values_snapshot['phantom_job']['id'])->toBe($phantomKnight->id);
    $this->postJson($url, [...$tokens, 'raid_position' => 'h1'])->assertConflict();

    $this->postJson($url, ['source_slot_id' => $target->id, 'target_slot_id' => $mainSlot->id,
        'expected_source_slot_state_token' => activity_slot_state_token($target->fresh()),
        'expected_target_slot_state_token' => activity_slot_state_token($mainSlot->fresh()),
        'reselection' => 'unrestricted', 'raid_position' => 'mt'])->assertOk();
    $snapshot = $mainSlot->assignments()->whereNull('ended_at')->sole()->field_values_snapshot;
    expect($snapshot['position']['key'])->toBe('mt')
        ->and($snapshot['character_class']['id'])->toBe($healerClass->id);
    // A scrape with no levels still retains the player's preferences.
    $character->classes()->updateExistingPivot($tankClass->id, ['level' => 0]);
    $character->classes()->updateExistingPivot($healerClass->id, ['level' => 0]);
    $this->getJson($progressUrl)->assertOk()
        ->assertJsonPath("classes.{$healerClass->id}.level", null)
        ->assertJsonPath("classes.{$healerClass->id}.is_preferred", true);
    $this->postJson($url, [...$tokens,
        'expected_source_slot_state_token' => activity_slot_state_token($mainSlot->fresh()),
        'expected_target_slot_state_token' => activity_slot_state_token($target->fresh()),
        'reselection' => 'unrestricted', 'raid_position' => 'mt', 'character_class_id' => $healerClass->id,
    ])->assertOk();
    $placement = $target->assignments()->whereNull('ended_at')->sole();
    expect($placement->field_values_snapshot['position']['key'])->toBe('mt')
        ->and($placement->field_values_snapshot['character_class']['id'])->toBe($healerClass->id);

    $this->getJson(route('groups.dashboard.activities.management-data', [$group, $activity]))->assertOk()
        ->assertJsonFragment(['shift_drop_class_roles' => ['healer']]);
    $edit = route('groups.dashboard.activities.slot-assignments.reselect', [$group, $activity, $target]);
    $editToken = ['expected_slot_state_token' => activity_slot_state_token($target->fresh())];
    $this->patchJson($edit, [...$editToken, 'reselection' => 'slot', 'character_class_id' => $tankClass->id])
        ->assertUnprocessable()->assertJsonValidationErrors('character_class_id');
    $this->patchJson($edit, [...$editToken, 'reselection' => 'slot', 'raid_position' => 'h1'])->assertOk();
    $this->patchJson($edit, [...$editToken, 'reselection' => 'unrestricted', 'character_class_id' => $tankClass->id])->assertConflict();
    $this->patchJson($edit, ['expected_slot_state_token' => activity_slot_state_token($target->fresh()), 'reselection' => 'unrestricted', 'character_class_id' => $tankClass->id])->assertOk();
    $retained = $target->assignments()->whereNull('ended_at')->sole();
    expect($retained->id)->toBe($placement->id)
        ->and($retained->attendance_status)->toBe($placement->attendance_status)
        ->and($retained->field_values_snapshot['character_class']['id'])->toBe($tankClass->id)
        ->and($retained->field_values_snapshot['position']['key'])->toBe('h1')
        ->and($retained->field_values_snapshot['phantom_job']['id'])->toBe($phantomKnight->id);
    $this->actingAs($user)->patchJson($edit, ['expected_slot_state_token' => activity_slot_state_token($target->fresh()), 'reselection' => 'slot', 'raid_position' => 'h1'])->assertForbidden();
});

it('rejects filled roster and bench swaps while allowing empty-target moves without duplicating assignees', function () {
    extract(createRosterAssignmentSetup());

    $rosterApplicant = createApplicantForAssignment($activity, $tankClass, $phantomKnight);
    $benchApplicant = createApplicantForAssignment($activity, $healerClass, $phantomBard);
    $secondBenchApplicant = createApplicantForAssignment($activity, $tankClass, $phantomBard);
    $secondBenchSlot = $activity->slots()->create([
        'group_key' => 'bench',
        'group_label' => ['en' => 'Bench'],
        'slot_key' => 'bench-slot-2',
        'slot_label' => ['en' => 'Bench 2'],
        'position_in_group' => 2,
        'sort_order' => 100,
    ]);
    $thirdBenchSlot = $activity->slots()->create([
        'group_key' => 'bench',
        'group_label' => ['en' => 'Bench'],
        'slot_key' => 'bench-slot-3',
        'slot_label' => ['en' => 'Bench 3'],
        'position_in_group' => 3,
        'sort_order' => 101,
    ]);

    $this->actingAs($owner);

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $rosterApplicant['application']->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot),
        'field_values' => [
            'character_class' => (string) $tankClass->id,
            'phantom_job' => (string) $phantomKnight->id,
        ],
    ])->assertOk();

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $benchSlot->id,
    ]), [
        'application_id' => $benchApplicant['application']->id,
        'expected_slot_state_token' => activity_slot_state_token($benchSlot),
        'field_values' => [],
    ])->assertOk();

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $secondBenchSlot->id,
    ]), [
        'application_id' => $secondBenchApplicant['application']->id,
        'expected_slot_state_token' => activity_slot_state_token($secondBenchSlot),
        'field_values' => [],
    ])->assertOk();

    $this->postJson(route('groups.dashboard.activities.slot-swaps.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
    ]), [
        'source_slot_id' => $mainSlot->id,
        'target_slot_id' => $benchSlot->id,
        'expected_source_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['assignments'])),
        'expected_target_slot_state_token' => activity_slot_state_token($benchSlot->fresh(['assignments'])),
    ])->assertStatus(422);

    $this->postJson(route('groups.dashboard.activities.slot-swaps.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
    ]), [
        'source_slot_id' => $mainSlot->id,
        'target_slot_id' => $thirdBenchSlot->id,
        'expected_source_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['assignments'])),
        'expected_target_slot_state_token' => activity_slot_state_token($thirdBenchSlot->fresh(['assignments'])),
    ])->assertOk();

    $this->postJson(route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]), [
        'application_id' => $benchApplicant['application']->id,
        'source_slot_id' => $benchSlot->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['assignments'])),
        'expected_source_slot_state_token' => activity_slot_state_token($benchSlot->fresh(['assignments'])),
        'field_values' => [
            'character_class' => (string) $healerClass->id,
            'phantom_job' => (string) $phantomBard->id,
        ],
    ])->assertOk();

    $this->postJson(route('groups.dashboard.activities.slot-swaps.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
    ]), [
        'source_slot_id' => $thirdBenchSlot->id,
        'target_slot_id' => $secondBenchSlot->id,
        'expected_source_slot_state_token' => activity_slot_state_token($thirdBenchSlot->fresh(['assignments'])),
        'expected_target_slot_state_token' => activity_slot_state_token($secondBenchSlot->fresh(['assignments'])),
    ])->assertOk();

    $mainSlot->refresh();
    $benchSlot->refresh();
    $secondBenchSlot->refresh();
    $thirdBenchSlot->refresh();
    $assignedCharacterIds = $activity->slots()
        ->whereNotNull('assigned_character_id')
        ->pluck('assigned_character_id')
        ->all();

    expect($mainSlot->assigned_character_id)->toBe($benchApplicant['character']->id)
        ->and($benchSlot->assigned_character_id)->toBeNull()
        ->and($secondBenchSlot->assigned_character_id)->toBe($rosterApplicant['character']->id)
        ->and($thirdBenchSlot->assigned_character_id)->toBe($secondBenchApplicant['character']->id)
        ->and($rosterApplicant['application']->fresh()->status)->toBe(ActivityApplication::STATUS_ON_BENCH)
        ->and($benchApplicant['application']->fresh()->status)->toBe(ActivityApplication::STATUS_ASSIGNED)
        ->and($secondBenchApplicant['application']->fresh()->status)->toBe(ActivityApplication::STATUS_ON_BENCH)
        ->and($assignedCharacterIds)->toHaveCount(count(array_unique($assignedCharacterIds)));
});

it('assigns a concrete holster for any applications while rejecting unavailable or foreign loadouts', function () {
    extract(createRosterAssignmentSetup());
    $prepop = BozjaHolster::create(['group_id' => $group->id, 'name' => ['en' => 'Any tank']]);
    $refill = BozjaHolster::create(['group_id' => $group->id, 'name' => ['en' => 'Tank refill'], 'type' => 'refill', 'parent_holster_id' => $prepop->id]);
    $foreign = BozjaHolster::create(['group_id' => Group::factory()->create()->id]);
    $inactive = BozjaHolster::create(['group_id' => $group->id, 'is_active' => false]);
    $version = ActivityTypeVersion::findOrFail($activity->activity_type_version_id);
    $version->update([
        'slot_schema' => [...$version->slot_schema, ['key' => 'holster_loadouts', 'label' => ['en' => 'Holster'], 'type' => 'holster_pair', 'source' => 'bozja_holsters']],
        'application_schema' => [...$version->application_schema, ['key' => 'holster_loadouts', 'label' => ['en' => 'Holsters'], 'type' => 'holster_pair_list', 'source' => 'bozja_holsters']],
    ]);
    $mainSlot->fieldValues()->create(['field_key' => 'holster_loadouts', 'field_label' => ['en' => 'Holster'], 'field_type' => 'holster_pair', 'source' => 'bozja_holsters']);
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));
    $application->answers()->updateOrCreate(['question_key' => 'holster_loadouts'], [
        'question_label' => ['en' => 'Holsters'],
        'question_type' => 'holster_pair_list', 'source' => 'bozja_holsters', 'value' => ['any'],
    ]);
    $url = route('groups.dashboard.activities.slot-assignments.store', ['group' => $group->slug, 'activity' => $activity->id, 'slot' => $mainSlot->id]);
    $payload = fn ($prepopId, $refillId = null) => [
        'application_id' => $application->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['fieldValues', 'assignments'])),
        'field_values' => ['character_class' => (string) $tankClass->id, 'phantom_job' => (string) $phantomKnight->id,
            'holster_loadouts' => ['prepop_id' => $prepopId, 'refill_id' => $refillId]],
    ];
    $this->actingAs($owner);
    foreach ([$foreign->id, $inactive->id, 'any'] as $invalid) {
        $this->postJson($url, $payload($invalid))->assertUnprocessable()->assertJsonValidationErrors('field_values.holster_loadouts');
    }
    $this->postJson($url, $payload($prepop->id))->assertUnprocessable()->assertJsonValidationErrors('field_values.holster_loadouts');
    $this->postJson($url, $payload($prepop->id, $refill->id))->assertOk()
        ->assertJsonPath('slot.application_matches.2.matches', true)
        ->assertJsonFragment(['prepop_label' => 'Any tank', 'refill_label' => 'Tank refill']);
});

it('assigns one of the exact holster pairs submitted with an application', function () {
    extract(createRosterAssignmentSetup());

    $prepop = BozjaHolster::query()->create([
        'group_id' => $group->id,
        'name' => ['en' => 'Caster Prepop'],
        'type' => BozjaHolster::TYPE_PREPOP,
        'is_active' => true,
    ]);
    $refill = BozjaHolster::query()->create([
        'group_id' => $group->id,
        'name' => ['en' => 'Caster Refill'],
        'type' => BozjaHolster::TYPE_REFILL,
        'parent_holster_id' => $prepop->id,
        'is_active' => true,
    ]);
    $unsubmittedRefill = BozjaHolster::query()->create([
        'group_id' => $group->id,
        'name' => ['en' => 'Alternate Caster Refill'],
        'type' => BozjaHolster::TYPE_REFILL,
        'parent_holster_id' => $prepop->id,
        'is_active' => true,
    ]);
    $version = ActivityTypeVersion::query()->findOrFail($activity->activity_type_version_id);
    $version->update([
        'slot_schema' => [
            ...$version->slot_schema,
            [
                'key' => 'holster_loadouts',
                'label' => ['en' => 'Holster Loadout'],
                'type' => 'holster_pair',
                'source' => 'bozja_holsters',
            ],
        ],
        'application_schema' => [
            ...$version->application_schema,
            [
                'key' => 'holster_loadouts',
                'label' => ['en' => 'Holster Loadouts'],
                'type' => 'holster_pair_list',
                'source' => 'bozja_holsters',
                'required' => true,
            ],
        ],
    ]);
    $mainSlot->fieldValues()->create([
        'field_key' => 'holster_loadouts',
        'field_label' => ['en' => 'Holster Loadout'],
        'field_type' => 'holster_pair',
        'source' => 'bozja_holsters',
        'value' => null,
    ]);
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));
    $application->answers()->updateOrCreate([
        'question_key' => 'holster_loadouts',
    ], [
        'question_label' => ['en' => 'Holster Loadouts'],
        'question_type' => 'holster_pair_list',
        'source' => 'bozja_holsters',
        'value' => [[
            'prepop_id' => $prepop->id,
            'refill_id' => $refill->id,
        ]],
    ]);

    $assignmentRoute = route('groups.dashboard.activities.slot-assignments.store', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'slot' => $mainSlot->id,
    ]);

    $this->actingAs($owner)
        ->postJson($assignmentRoute, [
            'application_id' => $application->id,
            'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['fieldValues', 'assignments'])),
            'field_values' => [
                'character_class' => (string) $tankClass->id,
                'phantom_job' => (string) $phantomKnight->id,
                'holster_loadouts' => [
                    'prepop_id' => (string) $prepop->id,
                    'refill_id' => (string) $unsubmittedRefill->id,
                ],
            ],
        ])
        ->assertStatus(422)
        ->assertJsonValidationErrors('field_values.holster_loadouts');

    $this->actingAs($owner)
        ->postJson($assignmentRoute, [
            'application_id' => $application->id,
            'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['fieldValues', 'assignments'])),
            'field_values' => [
                'character_class' => (string) $tankClass->id,
                'phantom_job' => (string) $phantomKnight->id,
                'holster_loadouts' => [
                    'prepop_id' => (string) $prepop->id,
                    'refill_id' => (string) $refill->id,
                ],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('slot.application_matches.2.abbreviation', 'H')
        ->assertJsonPath('slot.application_matches.2.matches', true);

    $storedPair = $mainSlot->fresh('fieldValues')
        ?->fieldValues
        ->firstWhere('field_key', 'holster_loadouts')
        ?->value;

    expect($storedPair)->toMatchArray([
        'prepop_id' => $prepop->id,
        'refill_id' => $refill->id,
        'prepop_label' => ['en' => 'Caster Prepop'],
        'refill_label' => ['en' => 'Caster Refill'],
    ]);
});

it('assigns a submitted standalone pre-pop holster and preserves its roster display and match', function () {
    extract(createRosterAssignmentSetup());
    $prepop = BozjaHolster::create(['group_id' => $group->id, 'name' => ['en' => 'Solo tank']]);
    $other = BozjaHolster::create(['group_id' => $group->id, 'name' => ['en' => 'Unsubmitted tank']]);
    $version = ActivityTypeVersion::findOrFail($activity->activity_type_version_id);
    $version->update([
        'slot_schema' => [...$version->slot_schema, ['key' => 'holster_loadouts', 'label' => ['en' => 'Holster'], 'type' => 'holster_pair', 'source' => 'bozja_holsters']],
        'application_schema' => [...$version->application_schema, ['key' => 'holster_loadouts', 'label' => ['en' => 'Holsters'], 'type' => 'holster_pair_list', 'source' => 'bozja_holsters']],
    ]);
    $mainSlot->fieldValues()->create(['field_key' => 'holster_loadouts', 'field_label' => ['en' => 'Holster'], 'field_type' => 'holster_pair', 'source' => 'bozja_holsters']);
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));
    $application->answers()->updateOrCreate(['question_key' => 'holster_loadouts'], [
        'question_label' => ['en' => 'Holsters'], 'question_type' => 'holster_pair_list',
        'source' => 'bozja_holsters', 'value' => [['prepop_id' => $prepop->id, 'refill_id' => null]],
    ]);
    $url = route('groups.dashboard.activities.slot-assignments.store', ['group' => $group->slug, 'activity' => $activity->id, 'slot' => $mainSlot->id]);
    $payload = fn ($holsterId) => [
        'application_id' => $application->id,
        'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['fieldValues', 'assignments'])),
        'field_values' => ['character_class' => (string) $tankClass->id, 'phantom_job' => (string) $phantomKnight->id,
            'holster_loadouts' => ['prepop_id' => $holsterId, 'refill_id' => null]],
    ];
    $this->actingAs($owner)->postJson($url, $payload($other->id))->assertUnprocessable()->assertJsonValidationErrors('field_values.holster_loadouts');
    $this->postJson($url, $payload($prepop->id))->assertOk()
        ->assertJsonPath('slot.application_matches.2.matches', true)
        ->assertJsonFragment(['prepop_label' => 'Solo tank', 'refill_label' => null]);
    expect($mainSlot->fresh('fieldValues')->fieldValues->firstWhere('field_key', 'holster_loadouts')->value)->toMatchArray([
        'prepop_id' => $prepop->id, 'refill_id' => null, 'prepop_label' => ['en' => 'Solo tank'], 'refill_label' => null,
    ]);
});

it('lets moderators ignore holster application choices when assigning from applications', function () {
    extract(createRosterAssignmentSetup());

    $prepop = BozjaHolster::query()->create([
        'group_id' => $group->id,
        'name' => ['en' => 'Tank Prepop'],
        'type' => BozjaHolster::TYPE_PREPOP,
        'is_active' => true,
    ]);
    $submittedRefill = BozjaHolster::query()->create([
        'group_id' => $group->id,
        'name' => ['en' => 'Submitted Tank Refill'],
        'type' => BozjaHolster::TYPE_REFILL,
        'parent_holster_id' => $prepop->id,
        'is_active' => true,
    ]);
    $alternateRefill = BozjaHolster::query()->create([
        'group_id' => $group->id,
        'name' => ['en' => 'Alternate Tank Refill'],
        'type' => BozjaHolster::TYPE_REFILL,
        'parent_holster_id' => $prepop->id,
        'is_active' => true,
    ]);
    $version = ActivityTypeVersion::query()->findOrFail($activity->activity_type_version_id);
    $version->update([
        'slot_schema' => [
            ...$version->slot_schema,
            [
                'key' => 'holster_loadouts',
                'label' => ['en' => 'Holster Loadout'],
                'type' => 'holster_pair',
                'source' => 'bozja_holsters',
            ],
        ],
        'application_schema' => [
            ...$version->application_schema,
            [
                'key' => 'holster_loadouts',
                'label' => ['en' => 'Holster Loadouts'],
                'type' => 'holster_pair_list',
                'source' => 'bozja_holsters',
                'required' => true,
            ],
        ],
    ]);
    $mainSlot->fieldValues()->create([
        'field_key' => 'holster_loadouts',
        'field_label' => ['en' => 'Holster Loadout'],
        'field_type' => 'holster_pair',
        'source' => 'bozja_holsters',
        'value' => null,
    ]);
    extract(createApplicantForAssignment($activity, $tankClass, $phantomKnight));
    $application->answers()->updateOrCreate([
        'question_key' => 'holster_loadouts',
    ], [
        'question_label' => ['en' => 'Holster Loadouts'],
        'question_type' => 'holster_pair_list',
        'source' => 'bozja_holsters',
        'value' => [[
            'prepop_id' => $prepop->id,
            'refill_id' => $submittedRefill->id,
        ]],
    ]);

    $this->actingAs($owner)
        ->postJson(route('groups.dashboard.activities.slot-assignments.store', [
            'group' => $group->slug,
            'activity' => $activity->id,
            'slot' => $mainSlot->id,
        ]), [
            'application_id' => $application->id,
            'expected_slot_state_token' => activity_slot_state_token($mainSlot->fresh(['fieldValues', 'assignments'])),
            'ignore_application_choices' => true,
            'field_values' => [
                'character_class' => (string) $tankClass->id,
                'phantom_job' => (string) $phantomKnight->id,
                'holster_loadouts' => [
                    'prepop_id' => (string) $prepop->id,
                    'refill_id' => (string) $alternateRefill->id,
                ],
            ],
        ])
        ->assertOk();

    $storedPair = $mainSlot->fresh('fieldValues')
        ?->fieldValues
        ->firstWhere('field_key', 'holster_loadouts')
        ?->value;

    expect($storedPair)->toMatchArray([
        'prepop_id' => $prepop->id,
        'refill_id' => $alternateRefill->id,
        'prepop_label' => ['en' => 'Tank Prepop'],
        'refill_label' => ['en' => 'Alternate Tank Refill'],
    ]);
});
