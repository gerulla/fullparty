<?php

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlotAssignment;
use App\Models\ActivityType;
use App\Models\ActivityTypeVersion;
use App\Models\AuditLog;
use App\Models\Character;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\User;
use App\Support\Input\TextInputSanitizer;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function createCrudActivityType(User $creator): ActivityType
{
    $type = ActivityType::factory()->create([
        'created_by_user_id' => $creator->id,
        'is_active' => true,
    ]);

    $version = ActivityTypeVersion::factory()->create([
        'activity_type_id' => $type->id,
        'published_by_user_id' => $creator->id,
        'name' => ['en' => 'Savage Prog'],
        'description' => ['en' => 'Eight-player progression run.'],
        'difficulty' => ActivityType::DIFFICULTY_SAVAGE,
        'default_min_item_level' => 710,
        'layout_schema' => [
            'groups' => [
                [
                    'key' => 'party-a',
                    'label' => ['en' => 'Party A'],
                    'size' => 2,
                    'composition_hint_key' => 'two-slot-test',
                    'composition_hints' => [
                        [
                            'position' => 1,
                            'accepts' => [
                                ['type' => 'role', 'key' => 'tank'],
                            ],
                        ],
                        [
                            'position' => 2,
                            'accepts' => [
                                ['type' => 'role', 'key' => 'healer'],
                            ],
                        ],
                    ],
                ],
            ],
        ],
        'slot_schema' => [
            [
                'key' => 'raid_position',
                'label' => ['en' => 'Raid Position'],
                'type' => 'single_select',
                'source' => 'static_options',
                'options' => [
                    ['key' => 'mt', 'label' => ['en' => 'MT']],
                    ['key' => 'ot', 'label' => ['en' => 'OT']],
                ],
            ],
        ],
        'application_schema' => [
            [
                'key' => 'raid_position',
                'label' => ['en' => 'Preferred Position'],
                'type' => 'single_select',
                'required' => false,
                'source' => 'static_options',
                'options' => [
                    ['key' => 'mt', 'label' => ['en' => 'MT']],
                    ['key' => 'ot', 'label' => ['en' => 'OT']],
                ],
            ],
        ],
        'progress_schema' => [
            'milestones' => [
                ['key' => 'clear', 'label' => ['en' => 'Clear'], 'order' => 1],
                ['key' => 'enrage', 'label' => ['en' => 'Enrage'], 'order' => 2],
            ],
        ],
        'bench_size' => 1,
        'prog_points' => [
            ['key' => 'clear', 'label' => ['en' => 'Clear']],
            ['key' => 'enrage', 'label' => ['en' => 'Enrage']],
        ],
    ]);

    $type->update([
        'current_published_version_id' => $version->id,
    ]);

    return $type->fresh('currentPublishedVersion');
}

it('allows moderators to create members-only application activities and disables guest applications', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $organizerCharacter = Character::factory()->primary()->create([
        'user_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);
    $startsAt = CarbonImmutable::now('UTC')->addDays(14)->setTime(20, 30);

    $this->actingAs($owner);

    $response = $this->post(route('groups.dashboard.activities.store', [
        'group' => $group->slug,
    ]), [
        'activity_type_id' => $activityType->id,
        'organized_by_user_id' => $owner->id,
        'organized_by_character_id' => $organizerCharacter->id,
        'status' => Activity::STATUS_DRAFT,
        'title' => 'Tuesday Savage Prog',
        'notes' => 'Bring food and pots.',
        'starts_at' => $startsAt->format('Y-m-d\TH:i'),
        'duration_hours' => 2.5,
        'datacenter' => 'Chaos',
        'intensity' => Activity::INTENSITY_HARDCORE,
        'min_item_level' => 720,
        'beginner_friendly' => true,
        'run_style' => Activity::RUN_STYLE_CLEAR,
        'target_prog_point_key' => 'enrage',
        'is_public' => false,
        'needs_application' => true,
        'allow_guest_applications' => true,
    ]);

    $response->assertRedirect(route('groups.dashboard.activities.index', [
        'group' => $group->slug,
    ]));

    /** @var Activity $activity */
    $activity = $group->activities()->latest('id')->firstOrFail();

    expect($activity->activity_type_id)->toBe($activityType->id)
        ->and($activity->organized_by_user_id)->toBe($owner->id)
        ->and($activity->organized_by_character_id)->toBe($organizerCharacter->id)
        ->and($activity->title)->toBe('Tuesday Savage Prog')
        ->and($activity->starts_at?->format('Y-m-d H:i'))->toBe($startsAt->format('Y-m-d H:i'))
        ->and($activity->duration_hours)->toBe(2.5)
        ->and($activity->datacenter)->toBe('Chaos')
        ->and($activity->intensity)->toBe(Activity::INTENSITY_HARDCORE)
        ->and($activity->min_item_level)->toBe(720)
        ->and($activity->beginner_friendly)->toBeTrue()
        ->and($activity->run_style)->toBe(Activity::RUN_STYLE_CLEAR)
        ->and($activity->target_prog_point_key)->toBe('enrage')
        ->and($activity->is_public)->toBeFalse()
        ->and($activity->needs_application)->toBeTrue()
        ->and($activity->allow_guest_applications)->toBeFalse()
        ->and($activity->secret_key)->toBeNull();

    expect($activity->slots()->count())->toBe(3);
    expect($activity->slots()->where('group_key', 'bench')->count())->toBe(1);
    expect($activity->slots()->where('group_key', '!=', 'bench')->count())->toBe(2);
    expect($activity->slots()->where('group_key', '!=', 'bench')->withCount('compositionHints')->get()->pluck('composition_hints_count')->all())
        ->toBe([1, 1]);
    expect($activity->progressMilestones()->count())->toBe(2);

    $auditLog = AuditLog::query()->where('action', 'group.activity.created')->sole();

    expect($auditLog->actor_user_id)->toBe($owner->id)
        ->and($auditLog->subject_type)->toBe(Activity::class)
        ->and($auditLog->subject_id)->toBe($activity->id)
        ->and($auditLog->metadata['activity_title'])->toBe('Tuesday Savage Prog')
        ->and($auditLog->metadata['needs_application'])->toBeTrue();
});

it('allows group admins to organize runs with their own character', function () {
    $owner = User::factory()->create();
    $admin = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $group->memberships()->create([
        'user_id' => $admin->id,
        'role' => GroupMembership::ROLE_ADMIN,
        'joined_at' => now(),
    ]);

    Character::factory()->primary()->create(['user_id' => $owner->id, 'name' => 'A Group Owner']);
    Character::factory()->create(['user_id' => $admin->id, 'name' => 'B Alternate']);
    $adminCharacter = Character::factory()->primary()->create(['user_id' => $admin->id, 'name' => 'Z Main']);
    $activityType = createCrudActivityType($owner);

    $this->actingAs($admin)
        ->get(route('groups.dashboard.activities.create', [
            'group' => $group->slug,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('organizerCharacters.0.id', $adminCharacter->id)
            ->where('organizerCharacters.0.user_id', $admin->id));

    $this->actingAs($admin)
        ->post(route('groups.dashboard.activities.store', [
            'group' => $group->slug,
        ]), [
            'activity_type_id' => $activityType->id,
            'status' => Activity::STATUS_DRAFT,
        ])
        ->assertRedirect(route('groups.dashboard.activities.index', [
            'group' => $group->slug,
        ]));

    $this->assertDatabaseHas('activities', [
        'group_id' => $group->id,
        'organized_by_user_id' => $admin->id,
        'organized_by_character_id' => $adminCharacter->id,
    ]);
});

it('saves group joining defaults on successful creation and keeps run instructions independent', function () {
    $moderator = User::factory()->create();
    $group = Group::factory()->withMember($moderator, GroupMembership::ROLE_MODERATOR)->create();
    $owner = $group->owner;
    $url = route('groups.dashboard.activities.store', $group);
    $instructions = ['discord_required' => true, 'invite_url' => 'https://discord.gg/example',
        'voice' => 'listen', 'channel' => 'Raid Lobby', 'gather_minutes' => 15, 'extra_steps' => 'Ask for the raid role.'];
    $data = ['activity_type_id' => createCrudActivityType($owner)->id, 'status' => 'draft',
        'starts_at' => now()->addDay()->utc()->format('Y-m-d\TH:i'), 'joining_instructions' => $instructions, 'save_joining_defaults' => true];

    $this->actingAs($moderator)->post($url, $data)->assertForbidden();
    expect($group->activities()->count())->toBe(0);
    $this->actingAs($owner)->post($url, [...$data, 'joining_instructions' => [...$instructions, 'invite_url' => 'https://example.com', 'channel' => '']])
        ->assertSessionHasErrors(['joining_instructions.invite_url', 'joining_instructions.channel']);
    expect($group->fresh()->default_joining_instructions)->toBeNull();
    $this->post($url, [...$data, 'frequency' => 'weekly', 'recurrence' => 'count', 'occurrences' => 2, 'recurrence_timezone' => 'UTC'])->assertSessionHasNoErrors();
    $runs = $group->activities()->orderBy('id')->get();
    expect($runs)->toHaveCount(2)
        ->and($runs->last()->joining_instructions)->toEqual($instructions)
        ->and($group->fresh()->default_joining_instructions)->toEqual($instructions);
    $this->get(route('groups.dashboard.activities.create', $group))->assertInertia(fn (Assert $page) => $page
        ->where('joiningDefaults.channel', 'Raid Lobby')->where('canSaveJoiningDefaults', true));
    $this->actingAs($moderator)->put(route('groups.dashboard.activities.update', [$group, $runs->first()]), [
        'joining_instructions' => [...$instructions, 'gather_minutes' => 0, 'voice' => 'none'],
    ])->assertSessionHasNoErrors();
    expect($runs->first()->fresh()->joining_instructions['gather_minutes'])->toBe(0)
        ->and($runs->first()->fresh()->joining_instructions['channel'])->toBeNull()
        ->and($group->fresh()->default_joining_instructions)->toEqual($instructions);
});

it('creates counted recurring runs with independent empty rosters at the selected local time', function (string $frequency, array $expected) {
    $this->travelTo(CarbonImmutable::parse('2027-01-01', 'UTC'));
    $owner = User::factory()->create();
    $group = Group::factory()->create(['owner_id' => $owner->id]);
    $type = createCrudActivityType($owner);
    $this->actingAs($owner)->post(route('groups.dashboard.activities.store', $group), [
        'activity_type_id' => $type->id, 'status' => 'scheduled', 'title' => 'Practice',
        'starts_at' => '2027-03-31T19:00', 'frequency' => $frequency,
        'recurrence' => 'count', 'occurrences' => 3, 'recurrence_timezone' => 'Europe/London',
    ])->assertSessionHasNoErrors();
    $runs = $group->activities()->orderBy('occurrence_number')->get();
    expect($runs->map(fn (Activity $run) => $run->starts_at->format('Y-m-d H:i'))->all())->toBe($expected)
        ->and($runs->last()->series->next_starts_at)->toBeNull();
    foreach ($runs as $run) {
        expect($run->slots()->count())->toBe(3)
            ->and($run->slots()->whereNotNull('assigned_character_id')->count())->toBe(0)
            ->and($run->applications()->count())->toBe(0)
            ->and($run->title)->toBe('Practice');
    }
})->with([
    'daily' => ['daily', ['2027-03-31 19:00', '2027-04-01 19:00', '2027-04-02 19:00']],
    'weekly' => ['weekly', ['2027-03-31 19:00', '2027-04-07 19:00', '2027-04-14 19:00']],
    'every two weeks' => ['fortnightly', ['2027-03-31 19:00', '2027-04-14 19:00', '2027-04-28 19:00']],
    'monthly from the 31st' => ['monthly', ['2027-03-31 19:00', '2027-04-30 19:00', '2027-05-31 19:00']],
]);

it('extends an ongoing series across a clock change, respects skipped dates and stops at the chosen run', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-19', 'UTC'));
    $owner = User::factory()->create();
    $group = Group::factory()->create(['owner_id' => $owner->id]);
    $this->actingAs($owner)->post(route('groups.dashboard.activities.store', $group), [
        'activity_type_id' => createCrudActivityType($owner)->id, 'status' => 'scheduled',
        'starts_at' => '2027-03-20T20:00', 'frequency' => 'weekly',
        'recurrence' => 'ongoing', 'recurrence_timezone' => 'Europe/London', 'scheduled_ahead' => 2, 'auto_schedule' => true,
    ])->assertSessionHasNoErrors();
    $runs = $group->activities()->orderBy('occurrence_number')->get();
    expect($runs)->toHaveCount(8)
        ->and($runs->where('status', 'scheduled')->pluck('occurrence_number')->all())->toBe([1, 2])
        ->and($runs[2]->starts_at->format('Y-m-d H:i'))->toBe('2027-04-03 19:00');
    $this->delete(route('groups.dashboard.activities.destroy', [$group, $runs[2]]))->assertSessionHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2027-03-28', 'UTC'));
    $this->artisan('runs:extend-recurring-schedules')->assertSuccessful();
    $this->artisan('runs:extend-recurring-schedules')->assertSuccessful();
    expect($group->activities()->where('occurrence_number', 9)->count())->toBe(1)
        ->and($group->activities()->where('starts_at', '>', now())->count())->toBe(8)
        ->and($group->activities()->where('starts_at', '>', now())->where('status', 'scheduled')->orderBy('occurrence_number')->pluck('occurrence_number')->all())->toBe([4, 5])
        ->and($group->activities()->where('occurrence_number', 3)->exists())->toBeFalse();
    $runs[5]->update(['status' => Activity::STATUS_ASSIGNED]);
    $this->delete(route('groups.dashboard.activities.destroy', [$group, $runs[4]]), ['include_following' => true])->assertSessionHasNoErrors();
    expect($runs[5]->fresh()->status)->toBe(Activity::STATUS_CANCELLED)
        ->and($runs[3]->fresh()->status)->toBe(Activity::STATUS_SCHEDULED)
        ->and($runs[4]->fresh())->toBeNull()
        ->and($runs[0]->series->next_starts_at)->toBeNull();
});

it('keeps only the chosen number of future runs open in a fixed series', function (bool $automatic) {
    $this->travelTo(CarbonImmutable::parse('2027-01-01', 'UTC'));
    $owner = User::factory()->create();
    $group = Group::factory()->create(['owner_id' => $owner->id]);
    $url = route('groups.dashboard.activities.store', $group);
    $payload = [
        'activity_type_id' => createCrudActivityType($owner)->id, 'status' => 'scheduled',
        'starts_at' => '2027-01-02T18:00', 'frequency' => 'daily', 'recurrence_timezone' => 'UTC',
        'recurrence' => 'count', 'occurrences' => 16, 'scheduled_ahead' => 2, 'auto_schedule' => $automatic,
    ];
    $this->actingAs($owner);
    if ($automatic) {
        $this->post($url, [...$payload, 'occurrences' => 17])->assertSessionHasErrors('occurrences');
        $this->post($url, [...$payload, 'occurrences' => 3, 'scheduled_ahead' => 4])->assertSessionHasErrors('scheduled_ahead');
        $this->post($url, [...$payload, 'recurrence' => 'ongoing', 'scheduled_ahead' => 9])->assertSessionHasErrors('scheduled_ahead');
    }
    $this->post($url, $payload)->assertSessionHasNoErrors();
    $runs = $group->activities()->orderBy('occurrence_number')->get();
    expect($runs)->toHaveCount(16)
        ->and($runs->where('status', 'scheduled')->pluck('occurrence_number')->all())->toBe([1, 2]);
    $runs[1]->update(['status' => Activity::STATUS_ASSIGNED]);
    $this->travelTo(CarbonImmutable::parse('2027-01-02 18:01', 'UTC'));
    $this->artisan('runs:extend-recurring-schedules')->assertSuccessful();
    $this->artisan('runs:extend-recurring-schedules')->assertSuccessful();
    expect($runs[1]->fresh()->status)->toBe(Activity::STATUS_ASSIGNED)
        ->and($runs[2]->fresh()->status)->toBe($automatic ? Activity::STATUS_SCHEDULED : Activity::STATUS_DRAFT)
        ->and($runs[3]->fresh()->status)->toBe(Activity::STATUS_DRAFT);
})->with(['daily automatic scheduling' => true, 'manual scheduling' => false]);

it('resizes a recurring calendar, cancels excess runs and stops further scheduling', function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-01', 'UTC'));
    $group = Group::factory()->create();
    $owner = $group->owner;
    $this->actingAs($owner)->post(route('groups.dashboard.activities.store', $group), [
        'activity_type_id' => createCrudActivityType($owner)->id, 'status' => 'scheduled',
        'starts_at' => '2027-01-02T18:00', 'frequency' => 'weekly', 'recurrence_timezone' => 'UTC',
        'recurrence' => 'ongoing', 'scheduled_ahead' => 4, 'auto_schedule' => true,
    ])->assertSessionHasNoErrors();

    $runs = $group->activities()->orderBy('occurrence_number')->get();
    $this->travelTo($runs[0]->starts_at->toImmutable()->addHour());
    $url = route('groups.dashboard.activities.series.show', [$group, $runs[1]]);
    $member = User::factory()->create();
    $group->memberships()->create(['user_id' => $member->id, 'role' => 'member']);
    $this->actingAs($member)->patchJson($url, [])->assertForbidden();
    $this->actingAs($owner);
    $options = $this->getJson($url)->assertOk()->assertJsonPath('future_count', 7)->json();
    $application = ActivityApplication::factory()->create(['activity_id' => $runs[3]->id]);
    $changes = ['revision' => $options['revision'], 'mode' => 'count', 'remaining' => 2, 'scheduled_ahead' => 1, 'auto_schedule' => false];
    $this->patchJson($url, $changes)->assertOk();
    $this->patchJson($url, $changes)->assertConflict();
    expect($application->fresh()->status)->toBe(ActivityApplication::STATUS_CANCELLED)
        ->and($runs[0]->fresh()->status)->toBe(Activity::STATUS_SCHEDULED)
        ->and($group->activities()->where('status', Activity::STATUS_CANCELLED)->count())->toBe(5);

    $options = $this->getJson($url)->assertJsonPath('remaining', 2)->json();
    $this->patchJson($url, [...$changes, 'revision' => $options['revision'], 'remaining' => 5, 'scheduled_ahead' => 3])->assertOk();
    expect($group->activities()->where('occurrence_number', '>', 8)->count())->toBe(3)
        ->and($group->activities()->where('starts_at', '>', now())->where('status', Activity::STATUS_SCHEDULED)->count())->toBe(3);

    $options = $this->getJson($url)->assertJsonPath('remaining', 5)->json();
    $this->patchJson($url, ['revision' => $options['revision'], 'mode' => 'stop'])->assertOk();
    $this->artisan('runs:extend-recurring-schedules')->assertSuccessful();
    expect($group->activities()->where('starts_at', '>', now())->whereNotIn('status', Activity::ARCHIVED_STATUSES)->exists())->toBeFalse()
        ->and($runs[0]->fresh()->status)->toBe(Activity::STATUS_SCHEDULED);
});

it('defaults activity discovery metadata from the group and activity type version', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
        'datacenter' => 'Light',
    ]);
    $activityType = createCrudActivityType($owner);

    $this->actingAs($owner);

    $this->post(route('groups.dashboard.activities.store', [
        'group' => $group->slug,
    ]), [
        'activity_type_id' => $activityType->id,
        'status' => Activity::STATUS_DRAFT,
    ])->assertRedirect(route('groups.dashboard.activities.index', [
        'group' => $group->slug,
    ]));

    /** @var Activity $activity */
    $activity = $group->activities()->latest('id')->firstOrFail();

    expect($activity->datacenter)->toBe('Light')
        ->and($activity->intensity)->toBe(Activity::INTENSITY_CASUAL)
        ->and($activity->min_item_level)->toBe(710)
        ->and($activity->beginner_friendly)->toBeFalse()
        ->and($activity->run_style)->toBe(Activity::RUN_STYLE_PROGRESSION);
});

it('rejects creating activities with past start times', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-26 12:00:30', 'UTC'));

    try {
        $owner = User::factory()->create();
        $group = Group::factory()->open()->create([
            'owner_id' => $owner->id,
        ]);
        $activityType = createCrudActivityType($owner);

        $this->actingAs($owner)
            ->post(route('groups.dashboard.activities.store', [
                'group' => $group->slug,
            ]), [
                'activity_type_id' => $activityType->id,
                'status' => Activity::STATUS_DRAFT,
                'starts_at' => '2026-05-26T11:59',
            ])
            ->assertSessionHasErrors(['starts_at']);

        expect($group->activities()->count())->toBe(0);
    } finally {
        CarbonImmutable::setTestNow();
    }
});

it('shows only non-bench slot counts on the group runs page', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);

    $this->actingAs($owner);

    $this->post(route('groups.dashboard.activities.store', [
        'group' => $group->slug,
    ]), [
        'activity_type_id' => $activityType->id,
        'status' => Activity::STATUS_SCHEDULED,
        'title' => 'Bench Count Check',
    ])->assertRedirect(route('groups.dashboard.activities.index', [
        'group' => $group->slug,
    ]));

    $activity = $group->activities()->latest('id')->firstOrFail();
    $assignedCharacter = Character::factory()->create();
    $activity->slots()
        ->where('group_key', '!=', 'bench')
        ->firstOrFail()
        ->update([
            'assigned_character_id' => $assignedCharacter->id,
            'assigned_by_user_id' => $owner->id,
        ]);

    expect($activity->slots()->count())->toBe(3)
        ->and($activity->slots()->where('group_key', '!=', 'bench')->count())->toBe(2);

    $this->actingAs($owner)
        ->get(route('groups.dashboard.activities.index', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('activities.0.id', $activity->id)
            ->where('activities.0.slot_count', 2)
            ->where('activities.0.difficulty', ActivityType::DIFFICULTY_SAVAGE)
            ->where('activities.0.assigned_slot_count', 1));
});

it('excludes historical applications from group runs page application counts', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);

    $this->actingAs($owner);

    $this->post(route('groups.dashboard.activities.store', [
        'group' => $group->slug,
    ]), [
        'activity_type_id' => $activityType->id,
        'status' => Activity::STATUS_SCHEDULED,
        'title' => 'Application Count Check',
    ])->assertRedirect(route('groups.dashboard.activities.index', [
        'group' => $group->slug,
    ]));

    $activity = $group->activities()->latest('id')->firstOrFail();

    foreach (ActivityApplication::ACTIVE_STATUSES as $status) {
        ActivityApplication::factory()->create([
            'activity_id' => $activity->id,
            'status' => $status,
        ]);
    }

    foreach ([ActivityApplication::STATUS_DECLINED, ActivityApplication::STATUS_CANCELLED, ActivityApplication::STATUS_WITHDRAWN] as $status) {
        ActivityApplication::factory()->create([
            'activity_id' => $activity->id,
            'status' => $status,
        ]);
    }

    $this->actingAs($owner)
        ->get(route('groups.dashboard.activities.index', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('activities.0.id', $activity->id)
            ->where('activities.0.application_count', count(ActivityApplication::ACTIVE_STATUSES)));
});

it('sanitizes activity free-text fields when creating and updating activities', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);
    $sanitizer = app(TextInputSanitizer::class);

    $this->actingAs($owner);

    $this->post(route('groups.dashboard.activities.store', [
        'group' => $group->slug,
    ]), [
        'activity_type_id' => $activityType->id,
        'status' => Activity::STATUS_DRAFT,
        'title' => "  Tues\u{200B}day   Savage  ",
        'description' => " Line one\u{200B}\r\nLine\t two ",
        'notes' => " Bring\t food \r\n\r\n And pots ",
    ])->assertRedirect(route('groups.dashboard.activities.index', [
        'group' => $group->slug,
    ]));

    $activity = $group->activities()->latest('id')->firstOrFail();

    expect($activity->title)->toBe($sanitizer->sanitizeSingleLine("  Tues\u{200B}day   Savage  "))
        ->and($activity->description)->toBe($sanitizer->sanitizeMultiline(" Line one\u{200B}\r\nLine\t two "))
        ->and($activity->notes)->toBe($sanitizer->sanitizeMultiline(" Bring\t food \r\n\r\n And pots "));

    $this->put(route('groups.dashboard.activities.update', [
        'group' => $group->slug,
        'activity' => $activity->id,
    ]), [
        'title' => "  Upd\u{200B}ated   Run  ",
        'description' => " Fresh\r\n\r\nNotes ",
        'notes' => " New\tplan ",
    ])->assertRedirect(route('groups.dashboard.activities.show', [
        'group' => $group->slug,
        'activity' => $activity->id,
    ]));

    $activity->refresh();

    expect($activity->title)->toBe($sanitizer->sanitizeSingleLine("  Upd\u{200B}ated   Run  "))
        ->and($activity->description)->toBe($sanitizer->sanitizeMultiline(" Fresh\r\n\r\nNotes "))
        ->and($activity->notes)->toBe($sanitizer->sanitizeMultiline(" New\tplan "));

    $this->put(route('groups.dashboard.activities.update', [$group, $activity]), ['title' => '', 'description' => ''])
        ->assertSessionHasNoErrors();
    expect($activity->refresh()->title)->toBeNull()
        ->and($activity->description)->toBeNull()
        ->and($activity->notes)->toBe($sanitizer->sanitizeMultiline(" New\tplan "));
});

it('rejects activity descriptions and notes that exceed the configured limits', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);

    $this->actingAs($owner);

    $this->post(route('groups.dashboard.activities.store', [
        'group' => $group->slug,
    ]), [
        'activity_type_id' => $activityType->id,
        'status' => Activity::STATUS_DRAFT,
        'description' => str_repeat('d', Activity::DESCRIPTION_MAX_LENGTH + 1),
        'notes' => str_repeat('n', Activity::NOTES_MAX_LENGTH + 1),
    ])->assertSessionHasErrors(['description', 'notes']);

    expect($group->activities()->count())->toBe(0);

    $activity = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $activityType->current_published_version_id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_DRAFT,
        'description' => 'Original description',
        'notes' => 'Original notes',
    ]);

    $this->put(route('groups.dashboard.activities.update', [
        'group' => $group->slug,
        'activity' => $activity->id,
    ]), [
        'description' => str_repeat('d', Activity::DESCRIPTION_MAX_LENGTH + 1),
        'notes' => str_repeat('n', Activity::NOTES_MAX_LENGTH + 1),
    ])->assertSessionHasErrors(['description', 'notes']);

    expect($activity->fresh()->description)->toBe('Original description')
        ->and($activity->fresh()->notes)->toBe('Original notes');
});

it('forbids non moderators from creating activities', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $group->memberships()->create([
        'user_id' => $member->id,
        'role' => GroupMembership::ROLE_MEMBER,
        'joined_at' => now(),
    ]);
    $activityType = createCrudActivityType($owner);

    $this->actingAs($member);

    $response = $this->post(route('groups.dashboard.activities.store', [
        'group' => $group->slug,
    ]), [
        'activity_type_id' => $activityType->id,
        'status' => Activity::STATUS_DRAFT,
    ]);

    $response->assertForbidden();
    expect($group->activities()->count())->toBe(0);
});

it('preserves the selected calendar slot in both run creation pages', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    createCrudActivityType($owner);

    $params = ['group' => $group->slug, 'starts_at' => '2026-06-15T20:00'];
    $this->actingAs($owner);

    foreach (['CreateRun' => $params, 'Create' => [...$params, 'legacy' => 1]] as $component => $query) {
        $this->get(route('groups.dashboard.activities.create', $query))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component("Dashboard/Groups/Activities/{$component}")
                ->where('prefilledStartsAt', $params['starts_at']));
    }
});

it('opens the encounter library on played content and searches beyond the suggestions in batches', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create(['owner_id' => $owner->id]);
    $other = Group::factory()->open()->create();
    $types = collect(range(1, 12))->map(function (int $number) use ($owner) {
        $type = createCrudActivityType($owner);
        $type->update(['slug' => sprintf('raid-%02d', 13 - $number), 'draft_name' => ['en' => sprintf('Encounter %02d', $number)]]);

        return $type;
    });
    $types->last()->update(['is_active' => false]);
    $popular = $types[10];
    $favorite = $types[9];
    $run = fn ($group, $type, $status, $public) => Activity::factory()->create([
        'group_id' => $group->id, 'activity_type_version_id' => $type->current_published_version_id,
        'status' => $status, 'is_public' => $public, 'starts_at' => now()->subDay(),
    ]);
    $run($other, $popular, Activity::STATUS_COMPLETE, true);
    $run($other, $popular, Activity::STATUS_COMPLETE, true);
    $run($other, $favorite, Activity::STATUS_COMPLETE, true);
    $run($group, $popular, Activity::STATUS_CANCELLED, true);
    $this->artisan('runs:refresh-activity-popularity')->assertSuccessful();
    $url = route('groups.dashboard.activities.create', $group);
    $this->actingAs($owner)->get($url)->assertInertia(fn (Assert $page) => $page
        ->has('activityTypes', 9)->where('activityTypes.0.id', $popular->id));

    $run($group, $favorite, Activity::STATUS_COMPLETE, true);
    $this->get($url)->assertInertia(fn (Assert $page) => $page
        ->has('activityTypes', 9)
        ->where('activityTypes', fn ($options) => collect($options)->pluck('id')->all() === [
            $favorite->id, $popular->id, ...$types->take(7)->pluck('id')->all(),
        ]));

    $params = ['group' => $group->slug, 'q' => 'ENCOUNTER', 'difficulty' => 'savage'];
    $search = fn (array $params) => route('groups.dashboard.activities.create.encounters', $params);
    $this->getJson($search($params))->assertOk()->assertJsonCount(9, 'activities')->assertJsonPath('hasMore', true);
    $this->getJson($search([...$params, 'page' => 2]))->assertOk()->assertJsonCount(2, 'activities')
        ->assertJsonPath('activities.0.id', $favorite->id)->assertJsonPath('activities.1.id', $popular->id)
        ->assertJsonPath('activities.0.prog_points.0.key', 'clear')
        ->assertJsonPath('hasMore', false);
    $member = User::factory()->create();
    $group->memberships()->create(['user_id' => $member->id, 'role' => GroupMembership::ROLE_MEMBER, 'joined_at' => now()]);
    $this->actingAs($member)->getJson($search($params))->assertForbidden();
});

it('hides draft activities from non moderators on the dashboard runs page', function () {
    $owner = User::factory()->create();
    $member = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $group->memberships()->create([
        'user_id' => $member->id,
        'role' => GroupMembership::ROLE_MEMBER,
        'joined_at' => now(),
    ]);
    $activityType = createCrudActivityType($owner);

    $scheduledActivity = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $activityType->current_published_version_id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_SCHEDULED,
        'title' => 'Scheduled Run',
        'is_public' => true,
        'updated_at' => now()->subMinutes(10),
    ]);

    Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $activityType->current_published_version_id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_DRAFT,
        'is_public' => true,
    ]);

    $this->actingAs($member)
        ->get(route('groups.dashboard.activities.index', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('group_dashboard.id', $group->id)
            ->where('group_dashboard.current_user_role', GroupMembership::ROLE_MEMBER)
            ->where('group_dashboard.permissions.can_manage_activities', false)
            ->where('group_dashboard.permissions.can_leave', true)
            ->where('group_dashboard.permissions.can_toggle_notifications', true)
            ->has('activities', 1)
            ->where('activities.0.id', $scheduledActivity->id)
            ->where('activities.0.status', Activity::STATUS_SCHEDULED));

    $this->actingAs($owner)
        ->get(route('groups.dashboard.activities.index', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('activities', 2));
});

it('shows guests public runs and excludes members-only runs', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);

    $publicRun = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $activityType->current_published_version_id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_SCHEDULED,
        'title' => 'Public applications',
        'is_public' => true,
        'updated_at' => now()->subMinutes(10),
    ]);
    $membersOnlyRun = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $activityType->current_published_version_id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_SCHEDULED,
        'title' => 'Members only applications',
        'is_public' => false,
        'updated_at' => now(),
    ]);
    Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $activityType->current_published_version_id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_DRAFT,
        'is_public' => true,
    ]);
    ActivityApplication::factory()->guest()->create([
        'activity_id' => $publicRun->id,
    ]);

    $this->get(route('groups.dashboard.activities.index', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard/Groups/Activities/Index')
            ->where('group_dashboard.id', $group->id)
            ->where('group_dashboard.current_user_role', null)
            ->where('group_dashboard.permissions.can_join', true)
            ->where('group_dashboard.permissions.can_view_members', false)
            ->where('group_dashboard.permissions.can_manage_activities', false)
            ->where('group_dashboard.permissions.can_toggle_notifications', false)
            ->where('group_dashboard.notifications.preferences', [])
            ->where('group.current_user_role', null)
            ->where('group.permissions.can_view_members', false)
            ->where('group.permissions.can_manage_activities', false)
            ->has('activities', 1)
            ->where('activities.0.id', $publicRun->id)
            ->where('activities.0.is_public', true)
            ->where('activities.0.has_existing_application', false));
});

it('rejects organizer characters that do not belong to the organizer user', function () {
    $owner = User::factory()->create();
    $otherUser = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);
    $foreignCharacter = Character::factory()->create([
        'user_id' => $otherUser->id,
    ]);

    $this->actingAs($owner);

    $response = $this->post(route('groups.dashboard.activities.store', [
        'group' => $group->slug,
    ]), [
        'activity_type_id' => $activityType->id,
        'organized_by_user_id' => $owner->id,
        'organized_by_character_id' => $foreignCharacter->id,
        'status' => Activity::STATUS_DRAFT,
    ]);

    $response->assertStatus(422);
    expect($group->activities()->count())->toBe(0);
});

it('updates mutable activity fields while keeping members-only access intact', function () {
    $owner = User::factory()->create();
    $moderator = User::factory()->create();
    $group = Group::factory()->inviteOnly()->create([
        'owner_id' => $owner->id,
    ]);
    $group->memberships()->create([
        'user_id' => $moderator->id,
        'role' => GroupMembership::ROLE_MODERATOR,
        'joined_at' => now(),
    ]);

    $activityType = createCrudActivityType($owner);
    $moderatorCharacter = Character::factory()->primary()->create([
        'user_id' => $moderator->id,
    ]);

    $activity = Activity::factory()->private()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $activityType->current_published_version_id,
        'organized_by_user_id' => $owner->id,
        'target_prog_point_key' => 'clear',
        'allow_guest_applications' => false,
        'datacenter' => 'Light',
        'intensity' => Activity::INTENSITY_CASUAL,
        'min_item_level' => 710,
        'beginner_friendly' => false,
        'run_style' => Activity::RUN_STYLE_PROGRESSION,
    ]);
    $updatedStartsAt = CarbonImmutable::now('UTC')->addDays(21)->setTime(21, 15);

    $this->actingAs($owner);

    $response = $this->put(route('groups.dashboard.activities.update', [
        'group' => $group->slug,
        'activity' => $activity->id,
    ]), [
        'organized_by_user_id' => $moderator->id,
        'organized_by_character_id' => $moderatorCharacter->id,
        'title' => 'Updated Run',
        'notes' => 'Updated moderator notes.',
        'starts_at' => $updatedStartsAt->format('Y-m-d\TH:i'),
        'duration_hours' => 3.5,
        'datacenter' => 'Aether',
        'intensity' => Activity::INTENSITY_MIDCORE,
        'min_item_level' => null,
        'beginner_friendly' => true,
        'run_style' => Activity::RUN_STYLE_RECLEAR,
        'target_prog_point_key' => 'enrage',
        'allow_guest_applications' => false,
    ]);

    $response->assertRedirect(route('groups.dashboard.activities.show', [
        'group' => $group->slug,
        'activity' => $activity->id,
    ]));

    $activity->refresh();

    expect($activity->organized_by_user_id)->toBe($moderator->id)
        ->and($activity->organized_by_character_id)->toBe($moderatorCharacter->id)
        ->and($activity->title)->toBe('Updated Run')
        ->and($activity->notes)->toBe('Updated moderator notes.')
        ->and($activity->starts_at?->format('Y-m-d H:i'))->toBe($updatedStartsAt->format('Y-m-d H:i'))
        ->and($activity->duration_hours)->toBe(3.5)
        ->and($activity->datacenter)->toBe('Aether')
        ->and($activity->intensity)->toBe(Activity::INTENSITY_MIDCORE)
        ->and($activity->min_item_level)->toBeNull()
        ->and($activity->beginner_friendly)->toBeTrue()
        ->and($activity->run_style)->toBe(Activity::RUN_STYLE_RECLEAR)
        ->and($activity->target_prog_point_key)->toBe('enrage')
        ->and($activity->is_public)->toBeFalse()
        ->and($activity->allow_guest_applications)->toBeFalse()
        ->and($activity->secret_key)->toBeNull();

    $auditLog = AuditLog::query()->where('action', 'group.activity.updated')->sole();

    expect($auditLog->actor_user_id)->toBe($owner->id)
        ->and($auditLog->subject_type)->toBe(Activity::class)
        ->and($auditLog->subject_id)->toBe($activity->id)
        ->and($auditLog->metadata['changes']['organized_by_user_id']['old'])->toBe($owner->id)
        ->and($auditLog->metadata['changes']['organized_by_user_id']['new'])->toBe($moderator->id)
        ->and($auditLog->metadata['changes']['datacenter']['new'])->toBe('Aether')
        ->and($auditLog->metadata['changes']['min_item_level']['new'])->toBeNull()
        ->and($auditLog->metadata['changes'])->not->toHaveKey('allow_guest_applications');
});

it('keeps the recorded host after membership ends until staff change the run', function (string $departure) {
    $host = User::factory()->create();
    $group = Group::factory()->withMember($host, GroupMembership::ROLE_MODERATOR)->create();
    $character = Character::factory()->for($host)->create();
    $originalHost = ['organized_by_user_id' => $host->id, 'organized_by_character_id' => $character->id];
    $future = Activity::factory()->for($group)->create($originalHost + ['status' => Activity::STATUS_SCHEDULED]);
    $past = Activity::factory()->for($group)->complete()->create($originalHost + ['starts_at' => now()->subWeek()]);

    $response = match ($departure) {
        'leave' => $this->actingAs($host)->post(route('groups.leave', $group)),
        'remove' => $this->actingAs($group->owner)->delete(route('groups.members.destroy', [$group, $host])),
        'ban' => $this->actingAs($group->owner)->post(route('groups.members.ban', [$group, $host])),
    };
    $response->assertRedirect()->assertSessionHasNoErrors();
    expect($group->memberships()->where('user_id', $host->id)->exists())->toBeFalse()
        ->and($host->organizedRuns()->whereKey([$past->id, $future->id])->count())->toBe(2);

    $update = route('groups.dashboard.activities.update', [$group, $future]);
    $this->actingAs($group->owner)
        ->get(route('groups.dashboard.activities.edit', [$group, $future]))
        ->assertInertia(fn (Assert $page) => $page->where('organizerCharacters', fn ($options) => collect($options)->contains('id', $character->id)));
    $this->put($update, $originalHost + ['title' => 'New title'])->assertSessionHasNoErrors();
    expect($future->refresh()->only(array_keys($originalHost)))->toBe($originalHost)
        ->and($future->title)->toBe('New title');

    $this->put($update, ['organized_by_user_id' => $group->owner_id])->assertSessionHasNoErrors();
    expect($future->refresh()->organized_by_user_id)->toBe($group->owner_id)
        ->and($future->organized_by_character_id)->toBeNull()
        ->and($past->refresh()->only(array_keys($originalHost)))->toBe($originalHost);
    $this->put($update, $originalHost)->assertSessionHasErrors('organized_by_user_id');
})->with(['leave', 'remove', 'ban']);

it('rejects updating activities with past start times', function () {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-05-26 12:00:30', 'UTC'));

    try {
        $owner = User::factory()->create();
        $group = Group::factory()->open()->create([
            'owner_id' => $owner->id,
        ]);
        $activityType = createCrudActivityType($owner);
        $activity = Activity::factory()->create([
            'group_id' => $group->id,
            'activity_type_id' => $activityType->id,
            'activity_type_version_id' => $activityType->current_published_version_id,
            'organized_by_user_id' => $owner->id,
            'status' => Activity::STATUS_DRAFT,
            'starts_at' => '2026-05-27 20:00:00',
        ]);

        $this->actingAs($owner)
            ->put(route('groups.dashboard.activities.update', [
                'group' => $group->slug,
                'activity' => $activity->id,
            ]), [
                'starts_at' => '2026-05-26T11:59',
            ])
            ->assertSessionHasErrors(['starts_at']);

        expect($activity->fresh()->starts_at?->format('Y-m-d H:i'))->toBe('2026-05-27 20:00');
    } finally {
        CarbonImmutable::setTestNow();
    }
});

it('accepts half-hour durations and rejects values outside the half-hour step', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);

    $this->actingAs($owner);

    $this->post(route('groups.dashboard.activities.store', [
        'group' => $group->slug,
    ]), [
        'activity_type_id' => $activityType->id,
        'status' => Activity::STATUS_DRAFT,
        'duration_hours' => 2.5,
    ])->assertRedirect(route('groups.dashboard.activities.index', [
        'group' => $group->slug,
    ]));

    $activity = $group->activities()->latest('id')->firstOrFail();

    expect($activity->duration_hours)->toBe(2.5);

    $this->put(route('groups.dashboard.activities.update', [
        'group' => $group->slug,
        'activity' => $activity->id,
    ]), [
        'duration_hours' => 2.25,
    ])->assertSessionHasErrors(['duration_hours']);

    expect($activity->fresh()->duration_hours)->toBe(2.5);
});

it('allows moderators to schedule a draft activity', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);

    $activity = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $activityType->current_published_version_id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_DRAFT,
    ]);

    $this->actingAs($owner)
        ->post(route('groups.dashboard.activities.schedule', [
            'group' => $group->slug,
            'activity' => $activity->id,
        ]))
        ->assertRedirect(route('groups.dashboard.activities.show', [
            'group' => $group->slug,
            'activity' => $activity->id,
        ]));

    $activity->refresh();

    expect($activity->status)->toBe(Activity::STATUS_SCHEDULED);

    $auditLog = AuditLog::query()->where('action', 'group.activity.updated')->sole();

    expect($auditLog->metadata['changes']['status']['old'])->toBe(Activity::STATUS_DRAFT)
        ->and($auditLog->metadata['changes']['status']['new'])->toBe(Activity::STATUS_SCHEDULED);
});

it('allows moderators to delete runs before roster publish', function (string $status) {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);

    $activity = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $activityType->current_published_version_id,
        'organized_by_user_id' => $owner->id,
        'status' => $status,
    ]);

    $this->actingAs($owner)
        ->delete(route('groups.dashboard.activities.destroy', [
            'group' => $group->slug,
            'activity' => $activity->id,
        ]))
        ->assertRedirect(route('groups.dashboard.activities.index', [
            'group' => $group->slug,
        ]));

    expect(Activity::query()->whereKey($activity->id)->exists())->toBeFalse();

    $auditLog = AuditLog::query()->where('action', 'group.activity.deleted')->sole();

    expect($auditLog->actor_user_id)->toBe($owner->id)
        ->and($auditLog->subject_id)->toBe($activity->id);
})->with([
    'draft' => [Activity::STATUS_DRAFT],
    'scheduled' => [Activity::STATUS_SCHEDULED],
]);

it('forbids cancelling runs before roster publish', function (string $status) {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);

    $activity = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $activityType->current_published_version_id,
        'organized_by_user_id' => $owner->id,
        'status' => $status,
    ]);

    $this->actingAs($owner)
        ->post(route('groups.dashboard.activities.cancel', [
            'group' => $group->slug,
            'activity' => $activity->id,
        ]), [
            'reason' => 'No longer needed.',
        ])
        ->assertForbidden();

    expect($activity->fresh()->status)->toBe($status);
})->with([
    'draft' => [Activity::STATUS_DRAFT],
    'scheduled' => [Activity::STATUS_SCHEDULED],
]);

it('forbids deleting runs after roster publish', function (string $status) {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);

    $activity = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $activityType->current_published_version_id,
        'organized_by_user_id' => $owner->id,
        'status' => $status,
    ]);

    $this->actingAs($owner)
        ->delete(route('groups.dashboard.activities.destroy', [
            'group' => $group->slug,
            'activity' => $activity->id,
        ]))
        ->assertForbidden();

    expect(Activity::query()->whereKey($activity->id)->exists())->toBeTrue();
})->with([
    'assigned' => [Activity::STATUS_ASSIGNED],
    'upcoming' => [Activity::STATUS_UPCOMING],
    'ongoing' => [Activity::STATUS_ONGOING],
]);

it('does not allow archived activities to be updated', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);

    $activity = Activity::factory()->complete()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $activityType->current_published_version_id,
        'organized_by_user_id' => $owner->id,
    ]);

    $this->actingAs($owner);

    $response = $this->put(route('groups.dashboard.activities.update', [
        'group' => $group->slug,
        'activity' => $activity->id,
    ]), [
        'title' => 'Should Not Save',
    ]);

    $response->assertForbidden();
    expect($activity->fresh()->title)->not->toBe('Should Not Save');
});

it('rejects invalid target prog points during activity creation', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);

    $this->actingAs($owner);

    $response = $this->post(route('groups.dashboard.activities.store', [
        'group' => $group->slug,
    ]), [
        'activity_type_id' => $activityType->id,
        'status' => Activity::STATUS_DRAFT,
        'target_prog_point_key' => 'not-a-real-prog-point',
    ]);

    $response->assertStatus(422);
    expect($group->activities()->count())->toBe(0);
    expect(AuditLog::query()->count())->toBe(0);
});

it('rejects prohibited fields during activity updates', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);
    $activity = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $activityType->current_published_version_id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_DRAFT,
        'is_public' => true,
        'needs_application' => true,
    ]);

    $this->actingAs($owner);

    $response = $this->put(route('groups.dashboard.activities.update', [
        'group' => $group->slug,
        'activity' => $activity->id,
    ]), [
        'status' => Activity::STATUS_CANCELLED,
        'needs_application' => false,
        'activity_type_id' => $activityType->id,
    ]);

    expect($response->getStatusCode())->toBe(302);
    expect($response->baseResponse->getSession()->has('errors'))->toBeTrue();

    $activity->refresh();

    expect($activity->status)->toBe(Activity::STATUS_DRAFT)
        ->and($activity->is_public)->toBeTrue()
        ->and($activity->needs_application)->toBeTrue();
    expect(AuditLog::query()->count())->toBe(0);
});

it('cancels active applications, preserves roster slots, and keeps guest status pages read only', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $activityType = createCrudActivityType($owner);

    $activity = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $activityType->id,
        'activity_type_version_id' => $activityType->current_published_version_id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_ASSIGNED,
        'needs_application' => true,
        'allow_guest_applications' => true,
        'is_public' => true,
    ]);

    $activity->slots()->create([
        'group_key' => 'bench',
        'group_label' => ['en' => 'Bench'],
        'slot_key' => 'bench-slot-1',
        'slot_label' => ['en' => 'Bench 1'],
        'position_in_group' => 1,
        'sort_order' => 999,
    ]);

    $rosterSlot = $activity->slots()->where('group_key', '!=', 'bench')->firstOrFail();
    $benchSlot = $activity->slots()->where('group_key', 'bench')->firstOrFail();

    $pendingUser = User::factory()->create();
    $pendingCharacter = Character::factory()->primary()->create([
        'user_id' => $pendingUser->id,
        'lodestone_id' => '10000001',
    ]);
    $pendingApplication = ActivityApplication::factory()->create([
        'activity_id' => $activity->id,
        'user_id' => $pendingUser->id,
        'selected_character_id' => $pendingCharacter->id,
        'status' => ActivityApplication::STATUS_PENDING,
    ]);

    $approvedUser = User::factory()->create();
    $approvedCharacter = Character::factory()->primary()->create([
        'user_id' => $approvedUser->id,
        'lodestone_id' => '10000002',
    ]);
    $approvedApplication = ActivityApplication::factory()->approved($owner)->create([
        'activity_id' => $activity->id,
        'user_id' => $approvedUser->id,
        'selected_character_id' => $approvedCharacter->id,
    ]);

    $benchApplication = ActivityApplication::factory()->guest()->create([
        'activity_id' => $activity->id,
        'status' => ActivityApplication::STATUS_ON_BENCH,
        'reviewed_by_user_id' => $owner->id,
        'reviewed_at' => now(),
    ]);
    $benchApplication->load('selectedCharacter');
    $benchApplicationAccessToken = $benchApplication->guest_access_token;

    $declinedApplication = ActivityApplication::factory()->guest()->declined($owner)->create([
        'activity_id' => $activity->id,
    ]);

    $withdrawnApplication = ActivityApplication::factory()->create([
        'activity_id' => $activity->id,
        'status' => ActivityApplication::STATUS_WITHDRAWN,
        'reviewed_at' => now(),
    ]);

    $rosterSlot->update([
        'assigned_character_id' => $approvedCharacter->id,
        'assigned_by_user_id' => $owner->id,
    ]);

    $rosterSlot->fieldValues()->firstOrFail()->update([
        'value' => [
            'key' => 'mt',
            'label' => ['en' => 'MT'],
        ],
    ]);

    $benchSlot->update([
        'assigned_character_id' => $benchApplication->selected_character_id,
        'assigned_by_user_id' => $owner->id,
    ]);

    ActivitySlotAssignment::query()->create([
        'activity_id' => $activity->id,
        'group_id' => $group->id,
        'activity_slot_id' => $rosterSlot->id,
        'character_id' => $approvedCharacter->id,
        'application_id' => $approvedApplication->id,
        'field_values_snapshot' => [
            'raid_position' => [
                'key' => 'mt',
                'label' => ['en' => 'MT'],
            ],
        ],
        'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
        'assigned_at' => now()->subHour(),
        'assigned_by_user_id' => $owner->id,
    ]);

    ActivitySlotAssignment::query()->create([
        'activity_id' => $activity->id,
        'group_id' => $group->id,
        'activity_slot_id' => $benchSlot->id,
        'character_id' => $benchApplication->selected_character_id,
        'application_id' => $benchApplication->id,
        'field_values_snapshot' => [],
        'attendance_status' => ActivitySlotAssignment::STATUS_ASSIGNED,
        'assigned_at' => now()->subMinutes(30),
        'assigned_by_user_id' => $owner->id,
    ]);

    $this->actingAs($owner);
    $sanitizer = app(TextInputSanitizer::class);
    $rawReason = "  Run\u{200B} cancelled due to\r\nserver instability.  ";
    $sanitizedReason = $sanitizer->sanitizeMultiline($rawReason);

    $response = $this->post(route('groups.dashboard.activities.cancel', [
        'group' => $group->slug,
        'activity' => $activity->id,
    ]), [
        'reason' => $rawReason,
    ]);

    $response->assertRedirect(route('groups.dashboard.activities.show', [
        'group' => $group->slug,
        'activity' => $activity->id,
    ]));

    $activity->refresh();
    $rosterSlot->refresh();
    $benchSlot->refresh();
    $pendingApplication->refresh();
    $approvedApplication->refresh();
    $benchApplication->refresh();
    $declinedApplication->refresh();
    $withdrawnApplication->refresh();

    expect($activity->status)->toBe(Activity::STATUS_CANCELLED);
    expect($activity->cancellationReason())->toBe($sanitizedReason);

    expect($pendingApplication->status)->toBe(ActivityApplication::STATUS_CANCELLED)
        ->and($pendingApplication->review_reason)->toBe($sanitizedReason)
        ->and($approvedApplication->status)->toBe(ActivityApplication::STATUS_CANCELLED)
        ->and($approvedApplication->review_reason)->toBe($sanitizedReason)
        ->and($benchApplication->status)->toBe(ActivityApplication::STATUS_CANCELLED)
        ->and($benchApplication->review_reason)->toBe($sanitizedReason)
        ->and($benchApplication->guest_access_token)->toBeNull()
        ->and($declinedApplication->status)->toBe(ActivityApplication::STATUS_DECLINED)
        ->and($withdrawnApplication->status)->toBe(ActivityApplication::STATUS_WITHDRAWN);

    expect($rosterSlot->assigned_character_id)->toBe($approvedCharacter->id)
        ->and($rosterSlot->assigned_by_user_id)->toBe($owner->id)
        ->and($benchSlot->assigned_character_id)->toBe($benchApplication->selected_character_id)
        ->and($benchSlot->assigned_by_user_id)->toBe($owner->id)
        ->and($rosterSlot->fieldValues()->firstOrFail()->fresh()->value)->toBe([
            'key' => 'mt',
            'label' => ['en' => 'MT'],
        ]);

    expect(ActivitySlotAssignment::query()->where('activity_id', $activity->id)->count())->toBe(2);
    expect(ActivitySlotAssignment::query()->where('activity_id', $activity->id)->whereNull('ended_at')->count())->toBe(0);

    expect(AuditLog::query()->where('action', 'group.activity.updated')->count())->toBe(1);
    expect(AuditLog::query()->where('action', 'group.activity.application.cancelled')->count())->toBe(3);

    $activityAuditLog = AuditLog::query()->where('action', 'group.activity.updated')->sole();

    expect($activityAuditLog->metadata['changes']['status']['new'])->toBe(Activity::STATUS_CANCELLED)
        ->and($activityAuditLog->metadata['changes']['review_reason']['new'])->toBe($sanitizedReason);

    $statusResponse = $this->get(route('groups.activities.application.status', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'accessToken' => $benchApplicationAccessToken,
    ]));

    $statusResponse->assertNotFound();

    $editResponse = $this->get(route('groups.activities.application.edit-guest', [
        'group' => $group->slug,
        'activity' => $activity->id,
        'accessToken' => $benchApplicationAccessToken,
    ]));

    $editResponse->assertNotFound();

    $managementDataResponse = $this->getJson(route('groups.dashboard.activities.management-data', [
        'group' => $group->slug,
        'activity' => $activity->id,
    ]));

    $managementDataResponse
        ->assertOk()
        ->assertJsonPath('activity.status', Activity::STATUS_CANCELLED)
        ->assertJsonPath('activity.cancellation_reason', $sanitizedReason);
});
