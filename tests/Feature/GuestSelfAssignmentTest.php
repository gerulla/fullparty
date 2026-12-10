<?php

use App\DTOs\LodestoneCharacterSearchResult;
use App\Events\ActivityManagementUpdated;
use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivitySlot;
use App\Models\ActivitySlotAssignment;
use App\Models\ActivityTypeVersion;
use App\Models\AuditLog;
use App\Models\Character;
use App\Models\CharacterClass;
use App\Models\Group;
use App\Models\GuestAccount;
use App\Models\PhantomJob;
use App\Models\User;
use App\Services\Groups\ActivitySlotAssignmentService;
use App\Services\Groups\ActivitySlotFieldDefinitionBuilder;
use App\Services\Lodestone\LodestoneCharacterSearchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    Event::fake([ActivityManagementUpdated::class]);
    $version = ActivityTypeVersion::factory()->create([
        'layout_schema' => ['groups' => [['key' => 'party', 'label' => ['en' => 'Party'], 'size' => 2]]],
        'slot_schema' => [['key' => 'position', 'type' => 'single_select', 'source' => 'static_options',
            'label' => ['en' => 'Position'], 'options' => [['key' => 'north', 'label' => ['en' => 'North']]]]],
        'application_schema' => [], 'bench_size' => 1,
    ]);
    $this->run = Activity::factory()->create([
        'activity_type_version_id' => $version->id, 'status' => Activity::STATUS_SCHEDULED,
        'is_public' => true, 'needs_application' => false, 'allow_guest_applications' => true,
    ]);
    $this->slot = $this->run->slots()->where('group_key', 'party')->firstOrFail();
    $this->input = [
        'guest_applicant' => ['lodestone_id' => '47431834', 'name' => 'Guest Adventurer', 'world' => 'Lich', 'datacenter' => 'Light'],
        'field_values' => ['position' => 'north'], 'expected_slot_state_token' => activity_slot_state_token($this->slot),
    ];
});

function guestAssignmentUrl(Activity $run, ActivitySlot|string $target, string $action = 'store'): string
{
    return route('groups.activities.guest-self-assignments.'.$action, [
        'group' => $run->group, 'activity' => $run,
        $target instanceof ActivitySlot ? 'slot' : 'accessToken' => $target,
    ]);
}

it('directly assigns a guest with a private token and no approval queue', function (bool $bench) {
    $this->run->update(['joining_instructions' => [
        'discord_required' => false, 'voice' => 'listen', 'channel' => 'Raid Lobby',
        'gather_minutes' => 15, 'invite_url' => null, 'extra_steps' => null,
    ]]);
    if ($bench) {
        $this->slot = ActivitySlot::factory()->create(['activity_id' => $this->run->id, 'group_key' => 'bench', 'slot_kind' => ActivitySlot::SLOT_KIND_BENCH]);
        $this->input['expected_slot_state_token'] = activity_slot_state_token($this->slot);
        $this->input['field_values'] = [];
    }
    $response = $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)->assertCreated();
    $registration = ActivityApplication::query()->sole();
    expect($registration->is_self_assignment)->toBeTrue()
        ->and($registration->user_id)->toBeNull()
        ->and($registration->selectedCharacter->user_id)->toBeNull()
        ->and($registration->status)->toBe($bench ? ActivityApplication::STATUS_ON_BENCH : ActivityApplication::STATUS_APPROVED)
        ->and($registration->guest_access_token)->toHaveLength(40)
        ->and(ActivityApplication::where('status', ActivityApplication::STATUS_PENDING)->count())->toBe(0);
    $assignment = ActivitySlotAssignment::query()->sole();
    expect($assignment->application_id)->toBe($registration->id)->and($assignment->assigned_by_user_id)->toBeNull();
    $audit = AuditLog::where('action', 'group.activity.roster.assigned')->sole();
    expect($audit->actor_user_id)->toBeNull()->and(json_encode($audit->metadata))->not->toContain($registration->guest_access_token);
    Event::assertDispatched(ActivityManagementUpdated::class, fn ($event) => $event->patch['updated_slots'][0]['id'] === $this->slot->id
        && ! str_contains(json_encode($event->patch), $registration->guest_access_token));
    $this->getJson($response->json('manage_url'))->assertOk()->assertJsonPath('can_withdraw', true)
        ->assertJsonMissingPath('guest_access_token');
    $overview = route('groups.activities.overview', [$this->run->group, $this->run]);
    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page
        ->where('guestUpcoming.items.0.id', $registration->id)
        ->where('guestUpcoming.items.0.display_status', $bench ? 'on_bench' : 'assigned')
        ->where('guestUpcoming.items.0.href', parse_url($overview, PHP_URL_PATH)));
    $this->flushSession();
    $this->get($overview)->assertInertia(fn ($page) => $page->where('guestRegistration', null)
        ->missing('activity.joining_instructions.channel'));
    $this->get($response->json('manage_url'), ['Accept' => 'text/html'])->assertRedirect($overview);
    $this->get($overview)->assertInertia(fn ($page) => $page
        ->where('guestRegistration.slot.id', $this->slot->id)
        ->where('activity.joining_instructions.channel', 'Raid Lobby')
        ->where('guestRegistration.manage_url', $response->json('manage_url'))
        ->where('guestAccount', null));
})->with([false, true]);

it('rejects unavailable runs and mismatched groups without creating guest records', function (array $changes) {
    $this->run->update($changes);
    $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)->assertNotFound();
    expect(ActivityApplication::count())->toBe(0)->and(Character::where('lodestone_id', '47431834')->exists())->toBeFalse();
})->with([
    [['allow_guest_applications' => false]], [['is_public' => false]], [['needs_application' => true]],
    [['status' => Activity::STATUS_DRAFT]], [['status' => Activity::STATUS_COMPLETE]], [['status' => Activity::STATUS_CANCELLED]],
]);

it('rejects authenticated guest impersonation and mismatched route models', function () {
    $other = Activity::factory()->create();
    $this->postJson(guestAssignmentUrl($this->run, $other->slots()->first()), $this->input)->assertNotFound();
    $this->postJson(route('groups.activities.guest-self-assignments.store', [
        'group' => Group::factory()->create(), 'activity' => $this->run, 'slot' => $this->slot,
    ]), $this->input)->assertNotFound();
    $this->actingAs(User::factory()->create())->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)->assertNotFound();
    $this->getJson(route('groups.activities.guest-self-assignments.jobs', [$this->run->group, $this->run, '47431834']))->assertNotFound();
    expect(ActivityApplication::count())->toBe(0);
});

it('blocks verified and claimed characters without changing their owner', function (string $field) {
    $character = Character::factory()->create(['lodestone_id' => '47431834', 'verified_at' => null, 'claimed_at' => null, $field => now()]);
    $original = $character->only(['user_id', 'name', 'world']);
    $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)
        ->assertUnprocessable()->assertJsonValidationErrors('guest_applicant.lodestone_id');
    expect($character->fresh()->only(array_keys($original)))->toBe($original)->and(ActivityApplication::count())->toBe(0);
})->with(['verified_at', 'claimed_at']);

it('rolls back invalid field choices and rejects stale or occupied slots', function () {
    $input = $this->input;
    $input['field_values']['position'] = 'invalid';
    $this->postJson(guestAssignmentUrl($this->run, $this->slot), $input)->assertUnprocessable()->assertJsonValidationErrors('field_values.position');
    expect(ActivityApplication::count())->toBe(0)->and(Character::where('lodestone_id', '47431834')->exists())->toBeFalse();
    $input['expected_slot_state_token'] = 'stale';
    $this->postJson(guestAssignmentUrl($this->run, $this->slot), $input)->assertConflict();
    $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)->assertCreated();
    $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)->assertConflict();
    $this->slot->refresh()->unsetRelations();
    $input = $this->input;
    $input['expected_slot_state_token'] = activity_slot_state_token($this->slot);
    $this->postJson(guestAssignmentUrl($this->run, $this->slot), $input)->assertUnprocessable();
    expect(ActivityApplication::count())->toBe(1)->and(ActivitySlotAssignment::count())->toBe(1);
});

it('rejects duplicate character registrations across different slots', function () {
    $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)->assertCreated();
    $second = $this->run->slots()->where('group_key', 'party')->whereKeyNot($this->slot->id)->firstOrFail();
    $this->input['expected_slot_state_token'] = activity_slot_state_token($second);
    $this->postJson(guestAssignmentUrl($this->run, $second), $this->input)->assertUnprocessable();
    expect(ActivityApplication::count())->toBe(1)->and($second->fresh()->assigned_character_id)->toBeNull();
});

it('withdraws only the token-owned registration after a host moves it and invalidates the token', function () {
    $token = $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)->assertCreated()->json('guest_access_token');
    $registration = ActivityApplication::query()->sole();
    $second = $this->run->slots()->where('group_key', 'party')->whereKeyNot($this->slot->id)->firstOrFail();
    app(ActivitySlotAssignmentService::class)->assignFromApplication($second, $registration,
        ['position' => 'north'], collect(app(ActivitySlotFieldDefinitionBuilder::class)->build($this->run->activityTypeVersion, $this->run->group_id))->keyBy('key')->all(),
        $this->run->group->owner_id, $this->slot->fresh());
    $other = Activity::factory()->create(['status' => Activity::STATUS_SCHEDULED, 'is_public' => true, 'allow_guest_applications' => true]);
    $this->getJson(guestAssignmentUrl($other, $token, 'show'))->assertNotFound();
    $this->deleteJson(guestAssignmentUrl($this->run, str_repeat('x', 40), 'destroy'))->assertNotFound();
    $this->deleteJson(guestAssignmentUrl($this->run, $token, 'destroy'))->assertOk();
    expect($second->fresh()->assigned_character_id)->toBeNull()
        ->and($registration->fresh()->status)->toBe(ActivityApplication::STATUS_WITHDRAWN)
        ->and($registration->fresh()->guest_access_token)->toBeNull()
        ->and(ActivitySlotAssignment::whereNull('ended_at')->count())->toBe(0);
    $this->getJson(guestAssignmentUrl($this->run, $token, 'show'))->assertNotFound();
    $this->deleteJson(guestAssignmentUrl($this->run, $token, 'destroy'))->assertNotFound();
});

it('keeps completed registrations read-only', function () {
    $token = $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)->assertCreated()->json('guest_access_token');
    $this->run->update(['status' => Activity::STATUS_COMPLETE]);
    $this->getJson(guestAssignmentUrl($this->run, $token, 'show'))->assertOk()->assertJsonPath('can_withdraw', false);
    $this->deleteJson(guestAssignmentUrl($this->run, $token, 'destroy'))->assertUnprocessable();
    expect($this->slot->fresh()->assigned_character_id)->not->toBeNull();
});

it('recovers a guest from its cookie and claims only its applications and unverified characters', function () {
    Notification::fake();
    $result = $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)->assertCreated();
    $registration = ActivityApplication::sole();
    $guest = GuestAccount::sole();
    expect($guest->name)->toMatch('/^Guest-[A-Za-z0-9]{8}$/');
    $cookie = $result->getCookie('fullparty_guest_session');
    expect($cookie->isHttpOnly())->toBeTrue();
    $this->flushSession();
    $this->withCookie('fullparty_guest_session', $cookie->getValue());
    $this->get(route('groups.activities.overview', [$this->run->group, $this->run]))->assertInertia(fn ($page) => $page
        ->where('guestAccount', $guest->name)->where('auth.user', null)->where('guestRegistration.slot.id', $this->slot->id));

    $normal = Activity::factory()->create(['activity_type_version_id' => $this->run->activity_type_version_id, 'is_public' => true,
        'needs_application' => true, 'allow_guest_applications' => true, 'status' => Activity::STATUS_SCHEDULED]);
    $this->post(route('groups.activities.application.store', [$normal->group, $normal]), [
        'guest_applicant' => [...$this->input['guest_applicant'], 'lodestone_id' => '84922111'],
    ])->assertSessionHasNoErrors();
    $second = $normal->applications()->sole();
    expect($second->guest_account_id)->toBe($guest->id);
    $unrelated = ActivityApplication::factory()->guest()->create(['applicant_lodestone_id' => $registration->applicant_lodestone_id]);
    $password = 'Long-unique-Password-123!';
    $this->post(route('register.store'), ['username' => 'GuestClaim', 'email' => 'new@example.test', 'guest_account' => $guest->name,
        'password' => $password, 'password_confirmation' => $password])->assertRedirect(route('verification.notice'));
    $user = User::where('email', 'new@example.test')->sole();
    $this->assertAuthenticatedAs($user);
    foreach ([$registration, $second] as $application) {
        expect($application->fresh()->user_id)->toBe($user->id)->and($application->fresh()->guest_access_token)->toBeNull()
            ->and($application->selectedCharacter->user_id)->toBe($user->id)->and($application->selectedCharacter->verified_at)->toBeNull()
            ->and($application->selectedCharacter->claimed_at)->toBeNull();
    }
    expect($unrelated->fresh()->user_id)->toBeNull()->and($unrelated->fresh()->guest_access_token)->not->toBeNull()
        ->and($this->slot->fresh()->assigned_character_id)->toBe($registration->selected_character_id);
    $this->getJson($result->json('manage_url'))->assertNotFound();
});

it('rejects taken social identities and emails and lets the same guest retry with a new identity', function () {
    Notification::fake();
    $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)->assertCreated();
    $guest = GuestAccount::sole();
    $existing = User::factory()->create();
    $existing->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => 'existing-google', 'provider_email' => $existing->email]);
    $identity = fn ($id, $email) => (new SocialiteUser)->map(['id' => $id, 'name' => 'New social user', 'email' => $email])
        ->setRaw(['email_verified' => true])->setToken('test-token');
    $provider = Mockery::mock();
    $provider->shouldReceive('user')->times(3)->andReturn($identity('existing-google', 'different@example.test'),
        $identity('another-google', $existing->email), $identity('new-google', 'new@example.test'));
    $provider->shouldReceive('redirect')->times(3)->andReturnUsing(function () {
        session()->put('state', 'test-google-state');

        return redirect('https://example.test/oauth');
    });
    Socialite::shouldReceive('driver')->with('google')->times(6)->andReturn($provider);
    foreach ([1, 2] as $attempt) {
        $this->get(route('google.redirect', ['guest_account' => $guest->name]))->assertRedirect('https://example.test/oauth');
        $this->get(route('google.callback', ['state' => 'test-google-state']))->assertRedirect(route('register'))->assertSessionHasErrors('claim');
        $this->assertGuest();
        expect(ActivityApplication::sole()->user_id)->toBeNull()->and($guest->fresh()->ended_at)->toBeNull();
    }
    $this->get(route('google.redirect', ['guest_account' => $guest->name]))->assertRedirect('https://example.test/oauth');
    $this->get(route('google.callback', ['state' => 'test-google-state']))->assertRedirect(route('dashboard'));
    $user = User::where('email', 'new@example.test')->sole();
    $this->assertAuthenticatedAs($user);
    expect($user->hasVerifiedEmail())->toBeTrue()->and($user->socialAccounts()->sole()->provider_user_id)->toBe('new-google')
        ->and(ActivityApplication::sole()->user_id)->toBe($user->id)->and(ActivityApplication::sole()->selectedCharacter->verified_at)->toBeNull();
});

it('rolls back account creation when a character has been linked since the guest signed up', function () {
    $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)->assertCreated();
    $registration = ActivityApplication::sole();
    $owner = User::factory()->create();
    $registration->selectedCharacter->update(['user_id' => $owner->id]);
    $this->post(route('register.store'), ['username' => 'GuestClaim', 'email' => 'conflict@example.test',
        'password' => 'Strong-Guest-Pass-123!', 'password_confirmation' => 'Strong-Guest-Pass-123!'])->assertSessionHasErrors('claim');
    expect(User::where('email', 'conflict@example.test')->exists())->toBeFalse()->and($registration->fresh()->user_id)->toBeNull()
        ->and($registration->selectedCharacter->fresh()->user_id)->toBe($owner->id)->and(GuestAccount::sole()->ended_at)->toBeNull();
});

it('does not let an old guest registration remove a subsequent manual assignment', function () {
    $token = $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)->assertCreated()->json('guest_access_token');
    $registration = ActivityApplication::query()->sole();
    // Simulate a later placement that no longer belongs to this registration.
    ActivitySlotAssignment::query()->sole()->update(['application_id' => null, 'assignment_source' => ActivitySlotAssignment::SOURCE_MANUAL]);
    $this->deleteJson(guestAssignmentUrl($this->run, $token, 'destroy'))->assertOk();
    expect($this->slot->fresh()->assigned_character_id)->toBe($registration->selected_character_id)
        ->and(ActivitySlotAssignment::whereNull('ended_at')->sole()->application_id)->toBeNull();
});

it('protects unverified account links during job lookup and assignment and invalidates account-owned registrations', function () {
    $character = Character::factory()->create(['lodestone_id' => '47431834', 'verified_at' => null, 'claimed_at' => null]);
    $ownerId = $character->user_id;
    $this->getJson(route('groups.activities.guest-self-assignments.jobs', [$this->run->group, $this->run, '47431834']))
        ->assertUnprocessable()->assertJsonValidationErrors('guest_applicant.lodestone_id');
    $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)
        ->assertUnprocessable()->assertJsonValidationErrors('guest_applicant.lodestone_id');
    expect($character->fresh()->user_id)->toBe($ownerId)->and($character->fresh()->verified_at)->toBeNull();
    $this->input['guest_applicant']['lodestone_id'] = '47431835';
    $token = $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)->assertCreated()->json('guest_access_token');
    $registration = ActivityApplication::query()->sole();
    $registration->update(['user_id' => $ownerId]);
    $this->getJson(guestAssignmentUrl($this->run, $token, 'show'))->assertNotFound();
    $this->deleteJson(guestAssignmentUrl($this->run, $token, 'destroy'))->assertNotFound();
    expect($this->slot->fresh()->assigned_character_id)->toBe($registration->selected_character_id);
});

it('returns up to ten eligible guest characters in Lodestone order after filtering account links', function () {
    Character::factory()->create(['lodestone_id' => '22', 'verified_at' => now()]);
    Character::factory()->create(['lodestone_id' => '33', 'verified_at' => null, 'claimed_at' => null]);
    $search = Mockery::mock(LodestoneCharacterSearchService::class);
    $search->shouldReceive('availableWorlds')->once()->andReturn(['Lich']);
    $search->shouldReceive('search')->once()->with('Guest Adventurer', 'Lich', PHP_INT_MAX)->andReturn([
        new LodestoneCharacterSearchResult('11', 'Guest Adventurer', 'Lich', 'Light', null, 'https://eu.finalfantasyxiv.com/lodestone/character/11/'),
        new LodestoneCharacterSearchResult('22', 'Protected Adventurer', 'Lich', 'Light', null, 'https://eu.finalfantasyxiv.com/lodestone/character/11/'),
        new LodestoneCharacterSearchResult('33', 'Linked Adventurer', 'Lich', 'Light', null, 'https://eu.finalfantasyxiv.com/lodestone/character/33/'),
        ...array_map(fn ($id) => new LodestoneCharacterSearchResult((string) $id, 'Another Adventurer', 'Lich', 'Light', null,
            "https://eu.finalfantasyxiv.com/lodestone/character/{$id}/"), range(40, 51)),
    ]);
    $this->app->instance(LodestoneCharacterSearchService::class, $search);
    $this->getJson(route('groups.activities.application.search-characters', [$this->run->group, $this->run, 'name' => 'Guest Adventurer', 'world' => 'Lich']))
        ->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('data.0.lodestone_id', '11')
        ->assertJsonPath('data.1.lodestone_id', '40')->assertJsonPath('data.9.lodestone_id', '48');
});

it('uses published job levels per category and accepts catalog choices for unavailable data', function (bool $lodestoneAvailable, bool $hasPhantomJobs) {
    $warrior = CharacterClass::create(['name' => 'Warrior', 'shorthand' => 'WAR', 'role' => 'tank']);
    $sage = CharacterClass::create(['name' => 'Sage', 'shorthand' => 'SGE', 'role' => 'healer']);
    $bard = PhantomJob::create(['name' => 'Phantom Bard', 'max_level' => 6]);
    $this->run->activityTypeVersion->update(['slot_schema' => [
        ['key' => 'position', 'type' => 'single_select', 'source' => 'character_classes'],
        ['key' => 'phantom', 'type' => 'single_select', 'source' => 'phantom_jobs'],
    ]]);
    $this->slot->fieldValues()->create(['field_key' => 'phantom', 'field_label' => ['en' => 'Phantom job'],
        'field_type' => 'single_select', 'source' => 'phantom_jobs']);
    $this->input['expected_slot_state_token'] = activity_slot_state_token($this->slot->fresh());
    $html = '<ul class="character__job"><li><div class="character__job__name">Warrior</div><div class="character__job__level">100</div></li></ul>';
    if ($hasPhantomJobs) {
        $html .= '<ul><li class="js__sp_job"><p class="character__support_job__name">Phantom Bard</p><p class="character__support_job__level">3</p></li></ul>';
    }
    Http::fake(['*/character/47431834/class_job/' => Http::response($lodestoneAvailable ? $html : '', $lodestoneAvailable ? 200 : 503)]);
    $this->getJson(route('groups.activities.guest-self-assignments.jobs', [$this->run->group, $this->run, '47431834']))
        ->assertOk()->assertExactJson([
            'character_classes' => $lodestoneAvailable ? [(string) $warrior->id] : null,
            'phantom_jobs' => $hasPhantomJobs ? [(string) $bard->id] : null,
        ]);
    $this->input['field_values'] = ['position' => (string) $sage->id, 'phantom' => (string) $bard->id];
    if ($lodestoneAvailable) {
        $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)
            ->assertUnprocessable()->assertJsonValidationErrors('field_values.position');
        $this->input['field_values']['position'] = (string) $warrior->id;
    }
    $this->postJson(guestAssignmentUrl($this->run, $this->slot), $this->input)->assertCreated();
    Http::assertSentCount(1);
})->with(['both job lists' => [true, true], 'classes only' => [true, false], 'Lodestone unavailable' => [false, false]]);
