<?php

use App\DTOs\LodestoneCharacterSearchResult;
use App\Events\ActivityManagementUpdated;
use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivityApplicationAnswer;
use App\Models\ActivitySlot;
use App\Models\ActivityType;
use App\Models\ActivityTypeVersion;
use App\Models\BozjaHolster;
use App\Models\BozjaItem;
use App\Models\Character;
use App\Models\CharacterClass;
use App\Models\Group;
use App\Models\RaidPosition;
use App\Models\User;
use App\Models\UserActivityApplicationDefault;
use App\Services\Groups\ActivitySlotBench;
use App\Services\Lodestone\LodestoneCharacterSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

function createGuestApplicationActivity(array $activityOverrides = []): Activity
{
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);

    $type = ActivityType::factory()->create([
        'created_by_user_id' => $owner->id,
    ]);

    $version = ActivityTypeVersion::factory()->create([
        'activity_type_id' => $type->id,
        'published_by_user_id' => $owner->id,
        'application_schema' => [
            [
                'key' => 'experience',
                'label' => ['en' => 'Experience'],
                'type' => 'textarea',
                'required' => true,
            ],
        ],
    ]);

    $type->update([
        'current_published_version_id' => $version->id,
    ]);

    return Activity::factory()->create(array_merge([
        'group_id' => $group->id,
        'activity_type_id' => $type->id,
        'activity_type_version_id' => $version->id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_SCHEDULED,
        'needs_application' => true,
        'allow_guest_applications' => true,
        'is_public' => true,
    ], $activityOverrides));
}

it('allows guests to submit applications when enabled', function () {
    $activity = createGuestApplicationActivity();

    Event::fake([ActivityManagementUpdated::class]);

    $response = $this->postJson(route('groups.activities.application.store', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]), [
        'guest_applicant' => [
            'lodestone_id' => '47431834',
            'name' => 'Warrior Light',
            'world' => 'Twintania',
            'datacenter' => 'Light',
            'avatar_url' => 'https://example.com/avatar.png',
        ],
        'notes' => 'Can flex healer if needed.',
        'answers' => [
            'experience' => 'Cleared to enrage.',
        ],
    ]);

    $application = ActivityApplication::query()->sole();
    $application->load('selectedCharacter');

    $viewUrl = route('groups.activities.application.status', [$activity->group, $activity, $application->guest_access_token]);
    $overview = route('groups.activities.overview', [$activity->group, $activity, 'view' => 'application', 'application_id' => $application->id]);
    $response->assertOk()
        ->assertJsonPath('application_id', $application->id)
        ->assertJsonPath('viewer_participation.application.view_url', $viewUrl)
        ->assertJsonPath('guestAccount', fn ($name) => is_string($name) && str_starts_with($name, 'Guest-'))
        ->assertJsonPath('pending_application_count', 1)
        ->assertSessionHas("activities.{$activity->id}.guest_applications.{$application->id}", $application->guest_access_token);

    $this->get($overview)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Groups/Activities/Overview')->where('viewer_participation.application.view_url', $viewUrl));
    $this->getJson($viewUrl)->assertOk()->assertJsonPath('application.id', $application->id)
        ->assertJsonPath('application.answers.experience', $application->answers->sole()->value);
    $this->flushSession();
    $this->get($overview)->assertOk()->assertDontSee($application->guest_access_token)
        ->assertInertia(fn (Assert $page) => $page->where('viewer_participation', null));

    expect($application->user_id)->toBeNull()
        ->and($application->selected_character_id)->not->toBeNull()
        ->and($application->applicant_lodestone_id)->toBe('47431834')
        ->and($application->applicant_character_name)->toBe('Warrior Light')
        ->and($application->applicant_world)->toBe('Twintania')
        ->and($application->applicant_datacenter)->toBe('Light')
        ->and($application->applicant_avatar_url)->toBe('https://example.com/avatar.png')
        ->and($application->status)->toBe(ActivityApplication::STATUS_PENDING)
        ->and($application->selectedCharacter?->user_id)->toBeNull()
        ->and($application->selectedCharacter?->lodestone_id)->toBe('47431834')
        ->and($application->selectedCharacter?->add_method)->toBe('guest_application');

    expect($application->answers)->toHaveCount(1);
    expect($application->answers->first()->question_key)->toBe('experience');

    Event::assertDispatched(
        ActivityManagementUpdated::class,
        fn (ActivityManagementUpdated $event): bool => $event->groupId === $activity->group_id
            && $event->activityId === $activity->id
            && $event->patch['pending_application_count'] === 1
            && $event->patch['queue_invalidate'] === true
            && $event->patch['queue_change_reason'] === 'application_created'
            && $event->patch['queue_new_application_count'] === 1
            && $event->patch['queue_new_application_ids'] === [$application->id]
    );
});

it('offers a shared optional squad within a large run and preserves it when older clients edit', function () {
    Event::fake([ActivityManagementUpdated::class]);
    $activity = createGuestApplicationActivity();
    $routes = [$activity->group, $activity];
    $guest = [
        'guest_applicant' => ['lodestone_id' => '47431834', 'name' => 'Warrior Light', 'world' => 'Lich', 'datacenter' => 'Light'],
        'answers' => ['experience' => 'Ready'],
    ];

    $activity->activityTypeVersion->update(['bench_size' => 8]);
    $this->getJson(route('groups.activities.application', $routes))->assertOk()->assertJsonPath('squadOptions', null);
    $this->postJson(route('groups.activities.application.store', $routes), $guest + ['squad' => 'Splendors'])
        ->assertUnprocessable()->assertJsonValidationErrors('squad');

    $activity->activityTypeVersion->update(['layout_schema' => ['groups' => [
        ['key' => 'party-a', 'size' => 8], ['key' => 'party-b', 'size' => 8], ['key' => 'party-c', 'size' => 8],
    ]]]);
    $this->getJson(route('groups.activities.application', $routes))->assertOk()->assertJsonPath('squadOptions', []);
    $this->postJson(route('groups.activities.application.store', $routes), $guest + ['squad' => 'Splendors'])->assertOk();
    $application = $activity->applications()->sole();
    $guestRoutes = [...$routes, $application->guest_access_token];
    Event::assertDispatched(ActivityManagementUpdated::class, fn ($event) => ($event->patch['squad_member_change'] ?? null) === [
        'application_id' => $application->id, 'squad_id' => $application->squad_id, 'name' => 'Warrior Light',
    ]);
    $this->putJson(route('groups.activities.application.update-guest', $guestRoutes), $guest)->assertOk();
    $this->getJson(route('groups.activities.application.edit-guest', $guestRoutes))->assertOk()
        ->assertJsonPath('application.squad', 'Splendors');
    $this->getJson(route('groups.activities.application.status', $guestRoutes))->assertOk()
        ->assertJsonPath('application.squad', 'Splendors');

    $user = User::factory()->create();
    $member = ['selected_character_id' => Character::factory()->for($user)->create()->id, 'answers' => ['experience' => 'Ready']];
    $this->actingAs($user)->getJson(route('groups.activities.application', $routes))->assertOk()
        ->assertJsonPath('squadOptions', ['Splendors']);
    $this->postJson(route('groups.activities.application.store', $routes), $member + ['squad' => '  splendors  '])->assertOk();
    expect($activity->squads()->sole()->applications()->count())->toBe(2);
    $this->putJson(route('groups.activities.application.update', $routes), $member + ['squad' => null])->assertOk();
    $memberApplication = $activity->applications()->where('user_id', $user->id)->sole();
    expect($memberApplication->squad_id)->toBeNull();
    Event::assertDispatched(ActivityManagementUpdated::class, fn ($event) => ($event->patch['squad_member_change'] ?? null) === ['application_id' => $memberApplication->id, 'squad_id' => null]);

    $other = createGuestApplicationActivity(['activity_type_id' => $activity->activity_type_id, 'activity_type_version_id' => $activity->activity_type_version_id]);
    $this->getJson(route('groups.activities.application', [$other->group, $other]))->assertOk()->assertJsonPath('squadOptions', []);
    $this->postJson(route('groups.activities.application.store', [$other->group, $other]), $member + ['squad' => 'Splendors'])->assertOk();
    expect($other->squads()->sole()->id)->not->toBe($application->squad_id);

    $this->actingAs($activity->group->owner)
        ->getJson(route('groups.dashboard.activities.applicant-queue.application', [...$routes, $application]))
        ->assertOk()->assertJsonPath('application.squad', 'Splendors')
        ->assertJsonPath('application.squad_id', $application->squad_id);
    $this->getJson(route('groups.dashboard.activities.management-data', $routes))
        ->assertOk()->assertJsonCount(1, 'activity.squad_members')
        ->assertJsonPath('activity.squad_members.0.application_id', $application->id)
        ->assertJsonPath('activity.squad_members.0.name', 'Warrior Light');
});

it('does not allow new applications after the run start time has passed', function () {
    $activity = createGuestApplicationActivity([
        'status' => Activity::STATUS_ASSIGNED,
        'starts_at' => now()->subMinute(),
    ]);

    $response = $this->post(route('groups.activities.application.store', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]), [
        'guest_applicant' => [
            'lodestone_id' => '47431834',
            'name' => 'Warrior Light',
            'world' => 'Twintania',
            'datacenter' => 'Light',
            'avatar_url' => 'https://example.com/avatar.png',
        ],
        'answers' => [
            'experience' => 'Too late.',
        ],
    ]);

    $response->assertForbidden();

    expect(ActivityApplication::query()->count())->toBe(0);
});

it('rejects oversized guest application notes and textarea answers', function () {
    $activity = createGuestApplicationActivity();
    $store = route('groups.activities.application.store', [$activity->group, $activity]);
    $guest = [
        'guest_applicant' => [
            'lodestone_id' => '47431834',
            'name' => 'Warrior Light',
            'world' => 'Twintania',
            'datacenter' => 'Light',
            'avatar_url' => 'https://example.com/avatar.png',
        ],
    ];
    $this->post($store, $guest + [
        'notes' => str_repeat('n', ActivityApplication::NOTES_MAX_LENGTH + 1),
    ])->assertSessionHasErrors('notes');
    $this->post($store, $guest + [
        'answers' => ['experience' => str_repeat('e', ActivityApplicationAnswer::TEXTAREA_VALUE_MAX_LENGTH + 1)],
    ])->assertSessionHasErrors('answers.experience');

    expect(ActivityApplication::query()->count())->toBe(0);
});

it('rejects guest applications when they are disabled', function () {
    $activity = createGuestApplicationActivity([
        'allow_guest_applications' => false,
    ]);

    $response = $this->post(route('groups.activities.application.store', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]), [
        'guest_applicant' => [
            'lodestone_id' => '47431834',
            'name' => 'Warrior Light',
            'world' => 'Twintania',
            'datacenter' => 'Light',
        ],
        'answers' => [
            'experience' => 'Cleared to enrage.',
        ],
    ]);

    $response->assertForbidden();
    expect(ActivityApplication::query()->count())->toBe(0);
});

it('rejects duplicate guest submissions until withdrawal and updates the roster queue', function () {
    $activity = createGuestApplicationActivity();
    $application = ActivityApplication::factory()->guest()->create([
        'activity_id' => $activity->id,
        'applicant_lodestone_id' => '47431834',
        'applicant_character_name' => 'Warrior Light',
        'applicant_world' => 'Twintania',
        'applicant_datacenter' => 'Light',
    ]);
    $url = route('groups.activities.application.store', [$activity->group, $activity]);
    $input = [
        'guest_applicant' => [
            'lodestone_id' => '47431834',
            'name' => 'Warrior Light',
            'world' => 'Twintania',
            'datacenter' => 'Light',
            'avatar_url' => 'https://example.com/avatar.png',
        ],
        'answers' => [
            'experience' => 'Trying again after withdrawing.',
        ],
    ];
    $this->post($url, $input)->assertUnprocessable();
    expect(ActivityApplication::count())->toBe(1);

    $accessToken = $application->guest_access_token;

    Event::fake([ActivityManagementUpdated::class]);

    $response = $this->delete(route('groups.activities.application.destroy-guest', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'accessToken' => $accessToken,
    ]));

    $response->assertRedirect(route('groups.activities.application', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]));

    expect($application->fresh()->status)->toBe(ActivityApplication::STATUS_WITHDRAWN);

    Event::assertDispatched(
        ActivityManagementUpdated::class,
        fn (ActivityManagementUpdated $event): bool => $event->groupId === $activity->group_id
            && $event->activityId === $activity->id
            && $event->patch['queue_change_reason'] === 'application_withdrawn'
            && $event->patch['queue_application_remove_ids'] === [$application->id]
            && $event->patch['queue_withdrawn_application_names'] === ['Warrior Light']
    );

    $this->post($url, $input)->assertRedirect()->assertSessionHasNoErrors();
    expect(ActivityApplication::count())->toBe(2)
        ->and(ActivityApplication::where('status', ActivityApplication::STATUS_PENDING)->count())->toBe(1);
});

it('allows authenticated users to submit applications with their own unverified character', function () {
    $activity = createGuestApplicationActivity([
        'allow_guest_applications' => false,
    ]);
    $user = User::factory()->create();
    $character = Character::factory()->unverified()->create([
        'user_id' => $user->id,
        'name' => 'Unverified Warrior',
        'world' => 'Lich',
        'datacenter' => 'Light',
        'lodestone_id' => '98765432',
    ]);

    $this->actingAs($user);

    $this->getJson(route('groups.activities.application', [$activity->group, $activity]))
        ->assertOk()->assertJsonPath('characters.0.id', $character->id);
    $response = $this->post(route('groups.activities.application.store', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]), [
        'selected_character_id' => $character->id,
        'notes' => 'Bringing caster.',
        'answers' => [
            'experience' => 'Seen phase three.',
        ],
    ]);

    $response
        ->assertRedirect(route('groups.activities.overview', [
            'group' => $activity->group->slug,
            'activity' => $activity->id,
            'view' => 'application',
        ]));

    $alt = Character::factory()->for($user)->create();
    $response = $this->postJson(route('groups.activities.application.store', [$activity->group, $activity]), [
        'selected_character_id' => $alt->id, 'answers' => ['experience' => 'Ready'],
    ])->assertOk();
    $application = ActivityApplication::query()->sole();
    $response->assertJsonPath('application_id', $application->id)
        ->assertJsonPath('viewer_participation.application.character_name', $character->name)
        ->assertJsonPath('viewer_participation.application.view_url', route('groups.activities.application', [$activity->group, $activity, 'view' => 'status']))
        ->assertJsonMissingPath('viewer_participation.application.guest_access_token')
        ->assertJsonPath('pending_application_count', 1);

    expect($application->user_id)->toBe($user->id)
        ->and($application->selected_character_id)->toBe($character->id)
        ->and($application->applicant_lodestone_id)->toBe('98765432')
        ->and($application->applicant_character_name)->toBe('Unverified Warrior')
        ->and($application->applicant_world)->toBe('Lich')
        ->and($application->applicant_datacenter)->toBe('Light');
});

it('resolves shared raid position choices for application questions', function () {
    $activity = createGuestApplicationActivity([
        'allow_guest_applications' => false,
    ]);
    RaidPosition::query()->create([
        'key' => 'mt',
        'name' => 'Main Tank',
        'sort_order' => 10,
        'is_active' => true,
    ]);
    RaidPosition::query()->create([
        'key' => 'ot',
        'name' => 'Off Tank',
        'sort_order' => 20,
        'is_active' => true,
    ]);
    $activity->activityTypeVersion->update([
        'application_schema' => [
            [
                'key' => 'preferred_raid_positions',
                'label' => ['en' => 'Preferred Raid Positions'],
                'type' => 'multi_select',
                'source' => 'raid_positions',
                'accepts_any' => true,
                'any_label' => ['en' => 'Put Me Anywhere Coach'],
            ],
        ],
    ]);
    $user = User::factory()->create();
    Character::factory()->primary()->create([
        'user_id' => $user->id,
    ]);

    $this->actingAs($user);

    $this->getJson(route('groups.activities.application', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]))->assertOk()
        ->assertJsonPath('applicationSchema.0.key', 'preferred_raid_positions')
        ->assertJsonPath('applicationSchema.0.options.0.key', 'mt')
        ->assertJsonPath('applicationSchema.0.options.0.label.en', 'Main Tank')
        ->assertJsonPath('applicationSchema.0.options.1.key', 'ot')
        ->assertJsonPath('applicationSchema.0.options.2.key', 'any')
        ->assertJsonPath('applicationSchema.0.options.2.label.en', 'Put Me Anywhere Coach');
});

it('only offers active holsters belonging to the activity group', function () {
    $activity = createGuestApplicationActivity([
        'allow_guest_applications' => false,
    ]);
    $availableHolster = BozjaHolster::query()->create([
        'group_id' => $activity->group_id,
        'name' => ['en' => 'Progression Holster'],
        'is_active' => true,
    ]);
    $holsterItem = BozjaItem::query()->create([
        'key' => 'lost-cure-test',
        'category' => 'lost_actions',
        'name' => ['en' => 'Lost Cure Test'],
        'classification' => 'lost_action',
        'cache_weight' => 2,
        'icon_url' => '/storage/bozja/lost-cure-test.webp',
    ]);
    $availableHolster->items()->attach($holsterItem->id, ['quantity' => 3]);
    BozjaHolster::query()->create([
        'group_id' => $activity->group_id,
        'name' => ['en' => 'Retired Holster'],
        'is_active' => false,
    ]);
    BozjaHolster::query()->create([
        'group_id' => Group::factory()->create()->id,
        'name' => ['en' => 'Another Group Holster'],
        'is_active' => true,
    ]);
    $activity->activityTypeVersion->update([
        'application_schema' => [[
            'key' => 'preferred_holster',
            'label' => ['en' => 'Preferred Holster'],
            'type' => 'single_select',
            'source' => 'bozja_holsters',
        ]],
    ]);
    $user = User::factory()->create();
    Character::factory()->primary()->create(['user_id' => $user->id]);

    $this->actingAs($user)
        ->getJson(route('groups.activities.application', [
            'group' => $activity->group->slug,
            'activity' => $activity->id,
        ]))
        ->assertOk()
        ->assertJsonCount(1, 'applicationSchema.0.options')
        ->assertJsonPath('applicationSchema.0.options.0.key', (string) $availableHolster->id)
        ->assertJsonPath('applicationSchema.0.options.0.label.en', 'Progression Holster')
        ->assertJsonPath('applicationSchema.0.options.0.meta.items.0.label.en', 'Lost Cure Test')
        ->assertJsonPath('applicationSchema.0.options.0.meta.items.0.icon_url', '/storage/bozja/lost-cure-test.webp')
        ->assertJsonPath('applicationSchema.0.options.0.meta.items.0.quantity', 3);
});

it('offers and records any holster as a guest application choice', function () {
    $activity = createGuestApplicationActivity();
    $activity->activityTypeVersion->update(['application_schema' => [[
        'key' => 'holster_loadouts', 'label' => ['en' => 'Holster Loadouts'],
        'type' => 'holster_pair_list', 'source' => 'bozja_holsters', 'required' => true,
    ]]]);
    $payload = ['answers' => ['holster_loadouts' => ['any']]];
    $payload['guest_applicant'] = [
        'lodestone_id' => '47431834', 'name' => 'Warrior Light', 'world' => 'Twintania',
        'datacenter' => 'Light', 'avatar_url' => 'https://example.com/avatar.png',
    ];

    $this->getJson(route('groups.activities.application', ['group' => $activity->group->slug, 'activity' => $activity->id]))
        ->assertOk()
        ->assertJsonPath('applicationSchema.0.accepts_any', true)
        ->assertJsonPath('applicationSchema.0.options.0.key', 'any');
    $this->post(route('groups.activities.application.store', ['group' => $activity->group->slug, 'activity' => $activity->id]), $payload)
        ->assertRedirect()->assertSessionHasNoErrors();

    expect(ActivityApplicationAnswer::query()->sole()->value)->toBe(['any']);
});

it('accepts a refill only when it belongs to the selected prepop', function () {
    $activity = createGuestApplicationActivity([
        'allow_guest_applications' => false,
    ]);
    $prepop = BozjaHolster::query()->create([
        'group_id' => $activity->group_id,
        'name' => ['en' => 'Caster Prepop'],
        'type' => BozjaHolster::TYPE_PREPOP,
        'is_active' => true,
    ]);
    $refill = BozjaHolster::query()->create([
        'group_id' => $activity->group_id,
        'name' => ['en' => 'Caster Refill'],
        'type' => BozjaHolster::TYPE_REFILL,
        'parent_holster_id' => $prepop->id,
        'is_active' => true,
    ]);
    $activity->activityTypeVersion->update([
        'application_schema' => [[
            'key' => 'holster_loadouts',
            'label' => ['en' => 'Holster Loadouts'],
            'type' => 'holster_pair_list',
            'source' => 'bozja_holsters',
            'required' => true,
        ]],
    ]);
    $user = User::factory()->create();
    $character = Character::factory()->primary()->create(['user_id' => $user->id]);

    $otherPrepop = BozjaHolster::query()->create([
        'group_id' => $activity->group_id,
        'name' => ['en' => 'Tank Prepop'],
        'type' => BozjaHolster::TYPE_PREPOP,
        'is_active' => true,
    ]);
    $this->actingAs($user)
        ->from(route('groups.activities.application', [
            'group' => $activity->group->slug,
            'activity' => $activity->id,
        ]))
        ->post(route('groups.activities.application.store', [
            'group' => $activity->group->slug,
            'activity' => $activity->id,
        ]), [
            'selected_character_id' => $character->id,
            'answers' => [
                'holster_loadouts' => [[
                    'prepop_id' => $otherPrepop->id,
                    'refill_id' => $refill->id,
                ]],
            ],
        ])
        ->assertSessionHasErrors('answers.holster_loadouts');

    expect(ActivityApplication::query()->count())->toBe(0);

    $this->actingAs($user)
        ->post(route('groups.activities.application.store', [
            'group' => $activity->group->slug,
            'activity' => $activity->id,
        ]), [
            'selected_character_id' => $character->id,
            'answers' => [
                'holster_loadouts' => [[
                    'prepop_id' => (string) $prepop->id,
                    'refill_id' => (string) $refill->id,
                ]],
            ],
        ])
        ->assertRedirect();

    expect(ActivityApplicationAnswer::query()->sole()->value)->toBe([[
        'prepop_id' => $prepop->id,
        'refill_id' => $refill->id,
    ]]);
});

it('saves and remembers a standalone pre-pop holster in an application', function () {
    $activity = createGuestApplicationActivity(['allow_guest_applications' => false]);
    $prepop = BozjaHolster::create(['group_id' => $activity->group_id, 'name' => ['en' => 'Solo pre-pop']]);
    $activity->activityTypeVersion->update(['application_schema' => [[
        'key' => 'holster_loadouts', 'label' => ['en' => 'Holster Loadouts'],
        'type' => 'holster_pair_list', 'source' => 'bozja_holsters', 'required' => true,
    ]]]);
    $user = User::factory()->create();
    $character = Character::factory()->primary()->create(['user_id' => $user->id]);
    $this->actingAs($user)->post(route('groups.activities.application.store', [
        'group' => $activity->group->slug, 'activity' => $activity->id,
    ]), [
        'selected_character_id' => $character->id,
        'answers' => ['holster_loadouts' => [['prepop_id' => $prepop->id, 'refill_id' => null]]],
        'remember_application_defaults' => true,
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect(ActivityApplicationAnswer::query()->sole()->value)->toBe([['prepop_id' => $prepop->id, 'refill_id' => null]]);
    expect(UserActivityApplicationDefault::query()->sole()->answers['holster_loadouts'])
        ->toBe([['prepop_id' => $prepop->id, 'refill_id' => null]]);
});

it('publishes the three DRS Suns for future runs and remembers an explicit zero separately from an unanswered honor', function () {
    $previousRun = createGuestApplicationActivity();
    $type = $previousRun->activityType;
    $oldVersion = $type->currentPublishedVersion;
    $draftOnly = ['key' => 'draft_only', 'label' => ['en' => 'Draft only'], 'type' => 'text'];
    $type->update(['slug' => 'delubrum-reginae-savage', 'draft_application_schema' => [$draftOnly]]);
    $command = 'activity-types:add-drs-suns';
    $this->artisan($command, ['--dry-run' => true])->assertSuccessful();
    expect($type->fresh()->draft_application_schema)->toBe([$draftOnly])
        ->and($type->versions()->count())->toBe(1);

    $this->artisan($command)->assertSuccessful();
    $this->artisan($command)->assertSuccessful();
    $type->refresh();
    $newVersion = $type->currentPublishedVersion;
    $keys = ['suns_of_fortitude', 'suns_of_valor', 'suns_of_succor'];
    expect($type->versions()->count())->toBe(2)
        ->and(array_column($type->draft_application_schema, 'key'))->toBe(['draft_only', ...$keys])
        ->and(array_column($newVersion->application_schema, 'key'))->toBe(['experience', ...$keys])
        ->and($previousRun->fresh()->activity_type_version_id)->toBe($oldVersion->id);

    $runAttributes = [
        'group_id' => $previousRun->group_id, 'activity_type_id' => $type->id,
        'activity_type_version_id' => $newVersion->id, 'status' => Activity::STATUS_SCHEDULED,
        'needs_application' => true, 'is_public' => true,
    ];
    $run = Activity::factory()->create($runAttributes);
    $nextRun = Activity::factory()->create($runAttributes);
    $player = Character::factory()->primary()->create();
    $this->actingAs($player->user);
    $url = route('groups.activities.application.store', [$previousRun->group, $run]);
    $payload = ['selected_character_id' => $player->id, 'remember_application_defaults' => true];
    $this->postJson($url, [...$payload, 'answers' => ['experience' => 'Learning', 'suns_of_valor' => 11]])
        ->assertUnprocessable()->assertJsonValidationErrors('answers.suns_of_valor');
    $this->post($url, [...$payload, 'answers' => [
        'experience' => 'Learning', 'suns_of_fortitude' => '0', 'suns_of_valor' => '', 'suns_of_succor' => '10',
    ]])->assertSessionHasNoErrors();

    $answers = $run->applications()->sole()->answers()->get()->keyBy('question_key');
    expect($answers['suns_of_fortitude']->value)->toBe(0)
        ->and($answers['suns_of_valor']->value)->toBeNull()
        ->and($answers['suns_of_succor']->value)->toBe(10);
    $this->getJson(route('groups.activities.application', [$previousRun->group, $nextRun]))
        ->assertOk()->assertJsonPath('rememberedApplicationDefaults.answers.suns_of_fortitude', '0')
        ->assertJsonMissingPath('rememberedApplicationDefaults.answers.suns_of_valor')
        ->assertJsonPath('rememberedApplicationDefaults.answers.suns_of_succor', '10');
});

it('remembers opted-in answers at submission and preserves them through edits', function () {
    $activity = createGuestApplicationActivity([
        'allow_guest_applications' => false,
    ]);
    $user = User::factory()->create();
    $character = Character::factory()->primary()->create([
        'user_id' => $user->id,
        'lodestone_id' => '55112233',
    ]);

    $this->actingAs($user);

    $this->post(route('groups.activities.application.store', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]), [
        'selected_character_id' => $character->id,
        'notes' => 'Remember this exact note.',
        'answers' => [
            'experience' => 'Remembered experience text.',
        ],
        'remember_application_defaults' => true,
    ])->assertRedirect(route('groups.activities.overview', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'view' => 'application',
    ]));

    $defaults = UserActivityApplicationDefault::query()->sole();

    expect($defaults->user_id)->toBe($user->id)
        ->and($defaults->activity_type_id)->toBe($activity->activity_type_id)
        ->and($defaults->selected_character_id)->toBe($character->id)
        ->and($defaults->notes)->toBe('Remember this exact note.')
        ->and($defaults->answers)->toBe([
            'experience' => 'Remembered experience text.',
        ]);

    $this->put(route('groups.activities.application.update', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]), [
        'selected_character_id' => $character->id,
        'notes' => 'Edited application notes.',
        'answers' => [
            'experience' => 'Edited application answer.',
        ],
        'remember_application_defaults' => true,
    ])->assertRedirect(route('groups.activities.application.confirmation', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]));
    expect($defaults->refresh()->notes)->toBe('Remember this exact note.')
        ->and($defaults->answers)->toBe(['experience' => 'Remembered experience text.']);
});

it('does not store remembered application defaults when the user opts out', function () {
    $activity = createGuestApplicationActivity([
        'allow_guest_applications' => false,
    ]);
    $user = User::factory()->create();
    $character = Character::factory()->primary()->create([
        'user_id' => $user->id,
        'lodestone_id' => '55112234',
    ]);

    $this->actingAs($user);

    $this->post(route('groups.activities.application.store', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]), [
        'selected_character_id' => $character->id,
        'notes' => 'Do not remember this.',
        'answers' => [
            'experience' => 'Skip saving defaults for this one.',
        ],
        'remember_application_defaults' => false,
    ])->assertRedirect(route('groups.activities.overview', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'view' => 'application',
    ]));

    expect(UserActivityApplicationDefault::query()->count())->toBe(0);
});

it('filters stale remembered application defaults before sending them to the new form', function () {
    $owner = User::factory()->create();
    $group = Group::factory()->open()->create([
        'owner_id' => $owner->id,
    ]);
    $type = ActivityType::factory()->create([
        'created_by_user_id' => $owner->id,
    ]);
    $version = ActivityTypeVersion::factory()->create([
        'activity_type_id' => $type->id,
        'published_by_user_id' => $owner->id,
        'application_schema' => [
            [
                'key' => 'jobs',
                'label' => ['en' => 'Jobs'],
                'type' => 'multi_select',
                'source' => 'character_classes',
            ],
            [
                'key' => 'experience',
                'label' => ['en' => 'Experience'],
                'type' => 'textarea',
            ],
        ],
    ]);

    $type->update([
        'current_published_version_id' => $version->id,
    ]);

    $activity = Activity::factory()->create([
        'group_id' => $group->id,
        'activity_type_id' => $type->id,
        'activity_type_version_id' => $version->id,
        'organized_by_user_id' => $owner->id,
        'status' => Activity::STATUS_SCHEDULED,
        'needs_application' => true,
        'allow_guest_applications' => false,
        'is_public' => true,
    ]);

    $whiteMage = CharacterClass::query()->create([
        'name' => 'White Mage',
        'shorthand' => 'WHM',
        'icon_url' => 'https://example.com/whm.png',
        'flaticon_url' => 'https://example.com/whm-flat.png',
        'role' => 'healer',
    ]);

    $user = User::factory()->create();
    Character::factory()->primary()->create([
        'user_id' => $user->id,
        'lodestone_id' => '55112236',
    ]);
    $otherCharacter = Character::factory()->primary()->create([
        'user_id' => User::factory()->create()->id,
        'lodestone_id' => '55112237',
    ]);

    UserActivityApplicationDefault::query()->forceCreate([
        'user_id' => $user->id,
        'activity_type_id' => $type->id,
        'selected_character_id' => $otherCharacter->id,
        'answers' => [
            'jobs' => [(string) $whiteMage->id, '999999'],
            'experience' => str_repeat('x', ActivityApplicationAnswer::TEXTAREA_VALUE_MAX_LENGTH + 1),
        ],
        'notes' => str_repeat('n', ActivityApplication::NOTES_MAX_LENGTH + 1),
    ]);

    $this->actingAs($user);

    $this->getJson(route('groups.activities.application', [
        'group' => $group->slug,
        'activity' => $activity->id,
    ]))->assertOk()
        ->assertJsonPath('rememberedApplicationDefaults.selected_character_id', null)
        ->assertJsonPath('rememberedApplicationDefaults.answers.jobs', [(string) $whiteMage->id])
        ->assertJsonPath('rememberedApplicationDefaults.notes', null)
        ->assertJsonMissingPath('rememberedApplicationDefaults.answers.experience');
});

it('allows reapplication after withdrawal but prevents duplicate pending submissions', function () {
    $activity = createGuestApplicationActivity([
        'allow_guest_applications' => false,
        'status' => Activity::STATUS_ASSIGNED,
        'starts_at' => now()->addHours(2),
    ]);
    $user = User::factory()->create();
    $character = Character::factory()->primary()->create([
        'user_id' => $user->id,
        'lodestone_id' => '22224444',
    ]);

    ActivityApplication::factory()->create([
        'activity_id' => $activity->id,
        'user_id' => $user->id,
        'selected_character_id' => $character->id,
        'status' => ActivityApplication::STATUS_WITHDRAWN,
        'applicant_lodestone_id' => $character->lodestone_id,
        'applicant_character_name' => $character->name,
        'applicant_world' => $character->world,
        'applicant_datacenter' => $character->datacenter,
    ]);

    $this->actingAs($user);

    $response = $this->post(route('groups.activities.application.store', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]), [
        'selected_character_id' => $character->id,
        'answers' => [
            'experience' => 'Back for another try.',
        ],
    ]);

    $response->assertRedirect(route('groups.activities.overview', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'view' => 'application',
    ]));

    expect(ActivityApplication::query()->where('activity_id', $activity->id)->count())->toBe(2);
    $application = ActivityApplication::where('activity_id', $activity->id)->where('status', ActivityApplication::STATUS_PENDING)->sole();

    $response = $this->actingAs($user)->post(route('groups.activities.application.store', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]), [
        'selected_character_id' => $character->id,
        'answers' => [
            'experience' => 'Accidental second tap.',
        ],
    ]);

    $response
        ->assertRedirect(route('groups.activities.overview', [
            'group' => $activity->group->slug,
            'activity' => $activity->id,
            'view' => 'application',
        ]));
    $this->getJson(route('groups.activities.application', [$activity->group, $activity, 'view' => 'status']))
        ->assertOk()->assertJsonPath('application.id', $application->id);

    expect(ActivityApplication::query()->where('activity_id', $activity->id)->count())->toBe(2);
});

it('excludes verified characters from guest search while retaining available results', function () {
    $activity = createGuestApplicationActivity();

    Character::factory()->create([
        'lodestone_id' => '41337960',
        'name' => 'Sara Kiki',
        'world' => 'Twintania',
        'datacenter' => 'Light',
    ]);

    $searchService = Mockery::mock(LodestoneCharacterSearchService::class);
    $searchService
        ->shouldReceive('availableWorlds')
        ->once()
        ->andReturn(['Twintania', 'Lich']);
    $searchService
        ->shouldReceive('search')
        ->once()
        ->with('Sara', 'Twintania', PHP_INT_MAX)
        ->andReturn([
            new LodestoneCharacterSearchResult(
                lodestoneId: '41337960',
                name: 'Sara Kiki',
                world: 'Twintania',
                dataCenter: 'Light',
                avatarUrl: 'https://example.com/avatar.png',
                profileUrl: 'https://na.finalfantasyxiv.com/lodestone/character/41337960/',
            ),
            new LodestoneCharacterSearchResult(
                lodestoneId: '41337961',
                name: 'Sara Free',
                world: 'Twintania',
                dataCenter: 'Light',
                avatarUrl: 'https://example.com/avatar.png',
                profileUrl: 'https://na.finalfantasyxiv.com/lodestone/character/41337961/',
            ),
        ]);

    app()->instance(LodestoneCharacterSearchService::class, $searchService);

    $response = $this->getJson(route('groups.activities.application.search-characters', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'name' => 'Sara',
        'world' => 'Twintania',
    ]));

    $response
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.lodestone_id', '41337961')
        ->assertJsonPath('data.0.name', 'Sara Free');
});

it('allows guests to review and edit an application until declined', function () {
    $activity = createGuestApplicationActivity(['status' => Activity::STATUS_ASSIGNED]);
    $originalSubmittedAt = now()->subDay()->startOfSecond();

    $application = ActivityApplication::factory()->guest()->create([
        'activity_id' => $activity->id,
        'submitted_at' => $originalSubmittedAt,
        'applicant_lodestone_id' => '47431834',
        'applicant_character_name' => 'Warrior Light',
        'applicant_world' => 'Twintania',
        'applicant_datacenter' => 'Light',
    ]);

    $application->answers()->delete();
    $application->answers()->create([
        'question_key' => 'experience',
        'question_label' => ['en' => 'Experience'],
        'question_type' => 'textarea',
        'source' => null,
        'value' => 'Cleared to enrage.',
    ]);

    $response = $this->get(route('groups.activities.application.status', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'accessToken' => $application->guest_access_token,
    ]));

    $url = route('groups.activities.overview', [$activity->group, $activity, 'view' => 'application', 'application_id' => $application->id]);
    $response->assertRedirect($url);
    $this->get($url)->assertInertia(fn (Assert $page) => $page->component('Groups/Activities/Overview')
        ->where('viewer_participation.application.character_name', 'Warrior Light'));
    $this->getJson(route('groups.activities.application.status', [$activity->group, $activity, $application->guest_access_token]))
        ->assertJsonPath('confirmation.can_edit', true)
        ->assertJsonPath('application.platforms', [])
        ->assertJsonPath('application.answers.experience', 'Cleared to enrage.');
    $response = $this->get(route('groups.activities.application.edit-guest', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'accessToken' => $application->guest_access_token,
    ]));

    $response
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Groups/Activities/Application')
            ->where('guestAccessToken', $application->guest_access_token)
            ->where('permissions.can_apply', false)
            ->where('permissions.can_apply_as_guest', true)
            ->where('application.applicant_character.name', 'Warrior Light')
            ->where('application.answers.experience', 'Cleared to enrage.'));

    expect($application->fresh()->edited_at)->toBeNull();

    Event::fake([ActivityManagementUpdated::class]);

    $response = $this->put(route('groups.activities.application.update-guest', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'accessToken' => $application->guest_access_token,
    ]), [
        'guest_applicant' => [
            'lodestone_id' => '47431834',
            'name' => 'Warrior Light',
            'world' => 'Lich',
            'datacenter' => 'Light',
            'avatar_url' => 'https://example.com/updated-avatar.png',
        ],
        'notes' => 'Updated notes.',
        'answers' => [
            'experience' => 'Reached clear.',
        ],
    ]);

    $response->assertRedirect(route('groups.activities.application.status', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'accessToken' => $application->guest_access_token,
    ]));

    $application->refresh();
    $application->load('answers', 'selectedCharacter');

    expect($application->applicant_world)->toBe('Lich')
        ->and($application->applicant_avatar_url)->toBe('https://example.com/updated-avatar.png')
        ->and($application->notes)->toBe('Updated notes.')
        ->and($application->status)->toBe(ActivityApplication::STATUS_PENDING)
        ->and($application->submitted_at?->equalTo($originalSubmittedAt))->toBeTrue()
        ->and($application->edited_at)->not->toBeNull()
        ->and($application->selectedCharacter?->user_id)->toBeNull()
        ->and($application->selectedCharacter?->world)->toBe('Lich')
        ->and($application->answers->sole()->value)->toBe('Reached clear.');

    Event::assertDispatched(
        ActivityManagementUpdated::class,
        fn (ActivityManagementUpdated $event): bool => $event->groupId === $activity->group_id
            && $event->activityId === $activity->id
            && $event->patch['queue_change_reason'] === 'application_updated'
            && $event->patch['queue_updated_application_names'] === ['Warrior Light']
    );

    $application->update(['status' => ActivityApplication::STATUS_DECLINED]);
    $this->get(route('groups.activities.application.status', [$activity->group, $activity, $application->guest_access_token]))
        ->assertNotFound();
});

it('allows guests to edit approved applications when they are not assigned to the main roster', function () {
    $activity = createGuestApplicationActivity([
        'status' => Activity::STATUS_SCHEDULED,
    ]);

    $application = ActivityApplication::factory()->guest()->assigned($activity->group->owner)->create([
        'activity_id' => $activity->id,
    ]);

    $editResponse = $this->get(route('groups.activities.application.edit-guest', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'accessToken' => $application->guest_access_token,
    ]));

    $editResponse->assertOk();

    $this->getJson(route('groups.activities.application.edit-guest', [$activity->group, $activity, $application->guest_access_token]))
        ->assertOk()->assertJsonPath('application.id', $application->id)
        ->assertJsonPath('permissions.can_edit_application', true)->assertJsonMissingPath('guestAccessToken');
    $this->getJson(route('groups.activities.application.edit-guest', [$activity->group, $activity, Str::random(40)]))
        ->assertNotFound();

    $statusResponse = $this->get(route('groups.activities.application.status', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'accessToken' => $application->guest_access_token,
    ]));

    $statusResponse->assertRedirect(route('groups.activities.overview', [$activity->group, $activity, 'view' => 'application', 'application_id' => $application->id]));
    $this->getJson(route('groups.activities.application.status', [$activity->group, $activity, $application->guest_access_token]))
        ->assertJsonPath('confirmation.can_edit', true)->assertJsonPath('confirmation.can_withdraw', true);

    $updateResponse = $this->putJson(route('groups.activities.application.update-guest', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'accessToken' => $application->guest_access_token,
    ]), [
        'guest_applicant' => [
            'lodestone_id' => $application->applicant_lodestone_id,
            'name' => $application->applicant_character_name,
            'world' => $application->applicant_world,
            'datacenter' => $application->applicant_datacenter,
            'avatar_url' => $application->applicant_avatar_url,
        ],
        'answers' => [
            'experience' => 'Updated before publish.',
        ],
    ]);

    $updateResponse->assertOk()->assertJsonPath('updated', true);

    expect($application->fresh()->status)->toBe(ActivityApplication::STATUS_ASSIGNED);
});

it('does not allow guests to submit applications for verified characters', function () {
    $activity = createGuestApplicationActivity();

    Character::factory()->create([
        'lodestone_id' => '47431834',
        'name' => 'Warrior Light',
        'world' => 'Twintania',
        'datacenter' => 'Light',
    ]);

    $response = $this->post(route('groups.activities.application.store', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]), [
        'guest_applicant' => [
            'lodestone_id' => '47431834',
            'name' => 'Warrior Light',
            'world' => 'Twintania',
            'datacenter' => 'Light',
        ],
        'answers' => [
            'experience' => 'Cleared to enrage.',
        ],
    ]);

    $response
        ->assertSessionHasErrors(['guest_applicant.lodestone_id']);

    expect(ActivityApplication::query()->count())->toBe(0);
});

it('marks guest main roster assignments as needing review when the application is edited', function () {
    $activity = createGuestApplicationActivity([
        'status' => Activity::STATUS_ASSIGNED,
    ]);

    $application = ActivityApplication::factory()->guest()->create([
        'activity_id' => $activity->id,
        'status' => ActivityApplication::STATUS_ASSIGNED,
    ]);
    $application->load('selectedCharacter');

    $slot = $activity->slots()->firstOrFail();
    $slot->update([
        'assigned_character_id' => $application->selectedCharacter->id,
        'assigned_by_user_id' => $activity->group->owner_id,
    ]);

    $editResponse = $this->get(route('groups.activities.application.edit-guest', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'accessToken' => $application->guest_access_token,
    ]));

    $editResponse->assertOk();

    $updateResponse = $this->put(route('groups.activities.application.update-guest', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'accessToken' => $application->guest_access_token,
    ]), [
        'guest_applicant' => [
            'lodestone_id' => $application->applicant_lodestone_id,
            'name' => $application->applicant_character_name,
            'world' => $application->applicant_world,
            'datacenter' => $application->applicant_datacenter,
            'avatar_url' => $application->applicant_avatar_url,
        ],
        'answers' => [
            'experience' => 'Needs re-review.',
        ],
    ]);

    $updateResponse->assertRedirect(route('groups.activities.application.status', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'accessToken' => $application->guest_access_token,
    ]));

    expect($application->fresh()->status)->toBe(ActivityApplication::STATUS_ASSIGNED)
        ->and($application->fresh()->answers()->where('question_key', 'experience')->value('value'))->toBe('Needs re-review.')
        ->and($slot->fresh()->assigned_character_id)->toBe($application->selectedCharacter->id)
        ->and($slot->fresh()->application_review_required_application_id)->toBe($application->id)
        ->and($slot->fresh()->application_review_required_at)->not->toBeNull();
});

it('marks guest fill-in assignments as needing review when the application is edited', function () {
    $activity = createGuestApplicationActivity([
        'status' => Activity::STATUS_ASSIGNED,
    ]);

    $application = ActivityApplication::factory()->guest()->create([
        'activity_id' => $activity->id,
        'status' => ActivityApplication::STATUS_ASSIGNED,
    ]);
    $application->load('selectedCharacter');

    $slot = ActivitySlot::factory()->create([
        'activity_id' => $activity->id,
        'slot_kind' => ActivitySlot::SLOT_KIND_FILL_IN,
        'group_key' => 'fill-ins',
        'group_label' => ['en' => 'Fill-ins'],
        'slot_key' => 'fill-in-slot-1',
        'slot_label' => ['en' => 'Fill in 1'],
        'position_in_group' => 1,
        'sort_order' => 999,
        'assigned_character_id' => $application->selectedCharacter->id,
        'assigned_by_user_id' => $activity->group->owner_id,
    ]);

    $updateResponse = $this->put(route('groups.activities.application.update-guest', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'accessToken' => $application->guest_access_token,
    ]), [
        'guest_applicant' => [
            'lodestone_id' => $application->applicant_lodestone_id,
            'name' => $application->applicant_character_name,
            'world' => $application->applicant_world,
            'datacenter' => $application->applicant_datacenter,
            'avatar_url' => $application->applicant_avatar_url,
        ],
        'answers' => [
            'experience' => 'Fill-in edit needs review.',
        ],
    ]);

    $updateResponse->assertRedirect(route('groups.activities.application.status', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'accessToken' => $application->guest_access_token,
    ]));

    expect($application->fresh()->status)->toBe(ActivityApplication::STATUS_ASSIGNED)
        ->and($application->fresh()->answers()->where('question_key', 'experience')->value('value'))->toBe('Fill-in edit needs review.')
        ->and($slot->fresh()->assigned_character_id)->toBe($application->selectedCharacter->id)
        ->and($slot->fresh()->application_review_required_application_id)->toBe($application->id)
        ->and($slot->fresh()->application_review_required_at)->not->toBeNull();
});

it('allows authenticated users to update applications after the roster is published when they are not assigned to the main roster', function () {
    $activity = createGuestApplicationActivity([
        'status' => Activity::STATUS_ASSIGNED,
        'allow_guest_applications' => false,
    ]);
    $user = User::factory()->create();
    $character = Character::factory()->primary()->create([
        'user_id' => $user->id,
    ]);

    $application = ActivityApplication::factory()->create([
        'activity_id' => $activity->id,
        'user_id' => $user->id,
        'selected_character_id' => $character->id,
        'applicant_lodestone_id' => $character->lodestone_id,
        'applicant_character_name' => $character->name,
        'applicant_world' => $character->world,
        'applicant_datacenter' => $character->datacenter,
        'status' => ActivityApplication::STATUS_PENDING,
    ]);

    $this->actingAs($user);

    $formUrl = route('groups.activities.application', [$activity->group, $activity]);
    $this->getJson($formUrl)->assertOk()->assertJsonPath('application.id', $application->id);
    $updateUrl = route('groups.activities.application.update', [$activity->group, $activity]);
    $this->putJson($updateUrl, ['application_id' => $application->id + 1])->assertConflict();
    $this->putJson($updateUrl, [
        'application_id' => $application->id,
        'selected_character_id' => $character->id,
        'answers' => ['experience' => 'Updated after publish.'],
    ])->assertOk()->assertJsonPath('updated', true);
    $this->getJson($formUrl.'?view=status')->assertOk()->assertJsonPath('application.answers.experience', 'Updated after publish.');

    expect($application->fresh()->answers()->where('question_key', 'experience')->value('value'))->toBe('Updated after publish.')
        ->and($application->fresh()->edited_at)->not->toBeNull();
});

it('marks authenticated bench assignments as needing review when the application is edited', function () {
    $activity = createGuestApplicationActivity([
        'status' => Activity::STATUS_ASSIGNED,
        'allow_guest_applications' => false,
    ]);
    $user = User::factory()->create();
    $character = Character::factory()->primary()->create([
        'user_id' => $user->id,
    ]);

    $application = ActivityApplication::factory()->create([
        'activity_id' => $activity->id,
        'user_id' => $user->id,
        'selected_character_id' => $character->id,
        'applicant_lodestone_id' => $character->lodestone_id,
        'applicant_character_name' => $character->name,
        'applicant_world' => $character->world,
        'applicant_datacenter' => $character->datacenter,
        'status' => ActivityApplication::STATUS_ON_BENCH,
    ]);

    $slot = ActivitySlot::factory()->create([
        'activity_id' => $activity->id,
        'slot_kind' => ActivitySlot::SLOT_KIND_BENCH,
        'group_key' => ActivitySlotBench::GROUP_KEY,
        'group_label' => ['en' => 'Bench'],
        'slot_key' => 'bench-slot-1',
        'slot_label' => ['en' => 'Bench 1'],
        'position_in_group' => 1,
        'sort_order' => 999,
        'assigned_character_id' => $character->id,
        'assigned_by_user_id' => $activity->group->owner_id,
    ]);

    $this->actingAs($user);

    $response = $this->put(route('groups.activities.application.update', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]), [
        'selected_character_id' => $character->id,
        'answers' => [
            'experience' => 'Bench edit still allowed.',
        ],
    ]);

    $response->assertRedirect(route('groups.activities.application.confirmation', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]));

    expect($application->fresh()->status)->toBe(ActivityApplication::STATUS_ON_BENCH)
        ->and($application->fresh()->answers()->where('question_key', 'experience')->value('value'))->toBe('Bench edit still allowed.')
        ->and($slot->fresh()->assigned_character_id)->toBe($character->id)
        ->and($slot->fresh()->application_review_required_application_id)->toBe($application->id)
        ->and($slot->fresh()->application_review_required_at)->not->toBeNull();
});

it('does not allow authenticated users to apply with a character already assigned to the run', function () {
    $activity = createGuestApplicationActivity([
        'allow_guest_applications' => false,
    ]);
    $user = User::factory()->create();
    $character = Character::factory()->primary()->create([
        'user_id' => $user->id,
    ]);

    $activity->slots()->firstOrFail()->update([
        'assigned_character_id' => $character->id,
        'assigned_by_user_id' => $activity->group->owner_id,
    ]);

    $this->actingAs($user);

    $response = $this->post(route('groups.activities.application.store', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]), [
        'selected_character_id' => $character->id,
        'answers' => [
            'experience' => 'Trying to apply while already assigned.',
        ],
    ]);

    $response->assertSessionHasErrors(['selected_character_id']);
    expect(ActivityApplication::query()->count())->toBe(0);
});

it('allows guests to withdraw approved applications and clears their assigned slot', function () {
    $activity = createGuestApplicationActivity([
        'status' => Activity::STATUS_SCHEDULED,
    ]);

    $application = ActivityApplication::factory()->guest()->assigned($activity->group->owner)->create([
        'activity_id' => $activity->id,
    ]);
    $application->load('selectedCharacter');

    $slot = $activity->slots()->firstOrFail();
    $slot->update([
        'assigned_character_id' => $application->selectedCharacter->id,
        'assigned_by_user_id' => $activity->group->owner_id,
    ]);

    $accessToken = $application->guest_access_token;

    $response = $this->delete(route('groups.activities.application.destroy-guest', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'accessToken' => $accessToken,
    ]));

    $response->assertRedirect(route('groups.activities.application', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
    ]));

    expect($application->fresh()->status)->toBe(ActivityApplication::STATUS_WITHDRAWN)
        ->and($application->fresh()->guest_access_token)->toBeNull()
        ->and($slot->fresh()->assigned_character_id)->toBeNull();

    $this->get(route('groups.activities.application.status', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'accessToken' => $accessToken,
    ]))->assertNotFound();
});

it('returns assigned guest applications back to the queue', function () {
    $activity = createGuestApplicationActivity();
    $owner = $activity->group->owner;

    $application = ActivityApplication::factory()->guest()->assigned($owner)->create([
        'activity_id' => $activity->id,
    ]);
    $application->load('selectedCharacter');

    $slot = $activity->slots()->firstOrFail();
    $slot->update([
        'assigned_character_id' => $application->selectedCharacter->id,
        'assigned_by_user_id' => $owner->id,
    ]);

    $this->actingAs($owner);

    $response = $this->postJson(route('groups.dashboard.activities.slot-unassignments.store', [
        'group' => $activity->group->slug,
        'activity' => $activity->id,
        'slot' => $slot->id,
    ]), [
        'expected_slot_state_token' => activity_slot_state_token($slot->fresh()),
    ]);

    $response
        ->assertOk()
        ->assertJsonPath('application.id', $application->id)
        ->assertJsonPath('application.is_guest', true)
        ->assertJsonPath('application.status', ActivityApplication::STATUS_PENDING)
        ->assertJsonPath('application.applicant_character.name', $application->applicant_character_name);

    expect($slot->fresh()->assigned_character_id)->toBeNull();
    expect($application->fresh()->status)->toBe(ActivityApplication::STATUS_PENDING);
});
