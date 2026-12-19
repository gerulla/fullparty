<?php

use App\Events\ActivityManagementUpdated;
use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivityType;
use App\Models\ActivityTypeVersion;
use App\Models\AuditLog;
use App\Models\Character;
use App\Models\Group;
use App\Models\NotificationEvent;
use App\Models\User;
use App\Services\Groups\ActivitySlotAssignmentService;
use App\Services\Groups\ActivitySlotDesignationService;
use App\Services\Groups\ActivitySlotSerializer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Event::fake([ActivityManagementUpdated::class]);
    $this->owner = User::factory()->create();
    Character::factory()->primary()->create(['user_id' => $this->owner->id]);
    $this->group = Group::factory()->create(['owner_id' => $this->owner->id]);
    $this->type = ActivityType::factory()->create(['slug' => 'delubrum-reginae-savage']);
    $version = ActivityTypeVersion::factory()->create([
        'activity_type_id' => $this->type->id,
        'layout_schema' => ['groups' => [['key' => 'party-a', 'label' => ['en' => 'Party A'], 'size' => 2]]],
        'slot_schema' => [], 'application_schema' => [], 'bench_size' => 0,
    ]);
    $this->activity = Activity::factory()->create([
        'group_id' => $this->group->id, 'activity_type_id' => $this->type->id,
        'activity_type_version_id' => $version->id, 'organized_by_user_id' => $this->owner->id,
        'status' => Activity::STATUS_ASSIGNED,
    ]);
    $this->slot = $this->activity->slots()->orderBy('id')->firstOrFail();
    $this->character = Character::factory()->primary()->create();
    $this->slot->update(['assigned_character_id' => $this->character->id, 'assigned_by_user_id' => $this->owner->id]);
    $this->url = route('groups.dashboard.activities.slot-designations.store', [$this->group, $this->activity, $this->slot]);
    $this->toggle = fn ($designation, $token = null) => $this->actingAs($this->owner)->postJson($this->url, [
        'designation' => $designation,
        'expected_slot_state_token' => $token ?? activity_slot_state_token($this->slot->fresh()),
    ]);
});

it('excludes unavailable specialist designations from slots and rejects them on assignment', function () {
    ($this->toggle)('darter')->assertUnprocessable()->assertJsonValidationErrors('designation');
    expect($this->slot->fresh()->is_darter)->toBeFalse();
    $payload = app(ActivitySlotSerializer::class)->serialize($this->slot->fresh());
    expect($payload['available_designations'])->not->toContain('darter');
});

it('toggles specialist marks with audit notifications and realtime updates', function () {
    $designation = 'duelist';
    $token = activity_slot_state_token($this->slot->fresh());
    $response = ($this->toggle)($designation, $token)->assertOk()->assertJsonPath('slot.is_'.$designation, true);
    expect($response->json('slot.available_designations'))->toContain($designation);
    ($this->toggle)($designation, $token)->assertConflict();
    expect(AuditLog::where('action', 'group.activity.roster.'.$designation.'_marked')->count())->toBe(1)
        ->and(NotificationEvent::where('type', 'assignments.designation_assigned')->count())->toBe(1);
    expect(NotificationEvent::where('type', 'assignments.designation_assigned')->first()->payload['designation_key'])->toBe($designation)
        ->and(NotificationEvent::where('type', 'assignments.designation_assigned')->first()->payload['designation_label'])->toBe(ucfirst($designation));
    Event::assertDispatched(ActivityManagementUpdated::class, fn ($event) => ($event->patch['updated_slots'][0]['is_'.$designation] ?? false) === true);
    ($this->toggle)($designation)->assertOk()->assertJsonPath('slot.is_'.$designation, false);
    expect(AuditLog::where('action', 'group.activity.roster.'.$designation.'_cleared')->count())->toBe(1)
        ->and(NotificationEvent::where('type', 'assignments.designation_removed')->count())->toBe(1);
});

it('keeps specialist marks independent of leadership marks', function () {
    $this->slot->update(['is_host' => true]);
    ($this->toggle)('duelist')->assertOk()->assertJsonPath('slot.is_host', true);
    ($this->toggle)('trapper')->assertOk()->assertJsonPath('slot.is_duelist', true);
    ($this->toggle)('raid_leader')->assertOk()
        ->assertJsonPath('slot.is_raid_leader', true)->assertJsonPath('slot.is_host', false)
        ->assertJsonPath('slot.is_duelist', true)->assertJsonPath('slot.is_trapper', true);
    expect(AuditLog::where('action', 'group.activity.roster.host_cleared')->count())->toBe(1)
        ->and(AuditLog::where('action', 'group.activity.roster.raid_leader_marked')->count())->toBe(1)
        ->and(NotificationEvent::where('type', 'assignments.designation_removed')->count())->toBe(1);
});

it('rejects specialist marks on empty seats and the bench', function () {
    $this->slot->update(['slot_kind' => 'bench']);
    ($this->toggle)('trapper')->assertUnprocessable()->assertJsonValidationErrors('slot');
    $this->slot->update(['slot_kind' => 'roster', 'assigned_character_id' => null]);
    ($this->toggle)('trapper')->assertUnprocessable()->assertJsonValidationErrors('slot');
});

it('allows an assigned fill-in to be marked and unmarked as party lead', function () {
    $this->slot->update(['slot_kind' => 'fill_in']);
    ($this->toggle)('host')->assertUnprocessable()->assertJsonValidationErrors('slot');
    ($this->toggle)('trapper')->assertUnprocessable()->assertJsonValidationErrors('slot');
    ($this->toggle)('raid_leader')->assertOk()->assertJsonPath('slot.is_raid_leader', true)
        ->assertJsonPath('slot.available_designations', ['raid_leader']);
    app(ActivitySlotDesignationService::class)->clearInvalidDesignations([$this->slot->fresh()], $this->owner);
    expect($this->slot->fresh()->is_raid_leader)->toBeTrue();
    ($this->toggle)('raid_leader')->assertOk()->assertJsonPath('slot.is_raid_leader', false);

    ($this->toggle)('raid_leader')->assertOk();
    $target = $this->activity->slots()->whereKeyNot($this->slot->id)->firstOrFail();
    $this->postJson(route('groups.dashboard.activities.slot-swaps.store', [$this->group, $this->activity]), [
        'source_slot_id' => $this->slot->id, 'target_slot_id' => $target->id,
        'expected_source_slot_state_token' => activity_slot_state_token($this->slot->fresh()),
        'expected_target_slot_state_token' => activity_slot_state_token($target),
    ])->assertOk();
    expect($target->fresh()->is_raid_leader)->toBeTrue()
        ->and($this->slot->fresh()->is_raid_leader)->toBeFalse();
    ($this->toggle)('raid_leader')->assertUnprocessable()->assertJsonValidationErrors('slot');
});

it('rejects unauthorized and archived requests', function () {
    $outsider = User::factory()->create();
    Character::factory()->primary()->create(['user_id' => $outsider->id]);
    $this->actingAs($outsider)->postJson($this->url, [
        'designation' => 'duelist', 'expected_slot_state_token' => activity_slot_state_token($this->slot->fresh()),
    ])->assertNotFound();
    $this->activity->update(['status' => Activity::STATUS_COMPLETE]);
    ($this->toggle)('duelist')->assertForbidden();
});

it('clears specialist marks on invalid slots and when replacing an assignee', function () {
    $column = 'is_duelist';
    $this->slot->update([$column => true, 'is_trapper' => true]);
    $application = ActivityApplication::factory()->create(['activity_id' => $this->activity->id]);
    app(ActivitySlotAssignmentService::class)->assignFromApplication(
        $this->slot->fresh(), $application, [], [], $this->owner->id,
    );
    expect($this->slot->fresh()->{$column})->toBeFalse()->and($this->slot->fresh()->is_trapper)->toBeFalse();
    $this->slot->update([$column => true, 'is_trapper' => true, 'assigned_character_id' => null]);
    app(ActivitySlotDesignationService::class)->clearInvalidDesignations([$this->slot->fresh()], $this->owner);
    expect($this->slot->fresh()->{$column})->toBeFalse()->and($this->slot->fresh()->is_trapper)->toBeFalse();
});

it('moves specialist marks with a swapped assignee', function () {
    $this->type->update(['slug' => 'the-baldesion-arsenal']);
    $column = 'is_darter';
    $target = $this->activity->slots()->whereKeyNot($this->slot->id)->firstOrFail();
    $this->slot->update([$column => true, 'is_trapper' => true]);
    $this->actingAs($this->owner)->postJson(route('groups.dashboard.activities.slot-swaps.store', [$this->group, $this->activity]), [
        'source_slot_id' => $this->slot->id, 'target_slot_id' => $target->id,
        'expected_source_slot_state_token' => activity_slot_state_token($this->slot->fresh()),
        'expected_target_slot_state_token' => activity_slot_state_token($target->fresh()),
    ])->assertOk();
    expect($this->slot->fresh()->{$column})->toBeFalse()->and($this->slot->fresh()->is_trapper)->toBeFalse()
        ->and($target->fresh()->{$column})->toBeTrue()->and($target->fresh()->is_trapper)->toBeTrue();
});
