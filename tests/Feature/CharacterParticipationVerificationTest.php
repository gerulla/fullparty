<?php

use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\Character;
use App\Models\CharacterRunVerification;
use App\Models\Group;
use App\Models\User;
use App\Services\Characters\ParticipationVerification;
use App\Services\Groups\ActivityCompletionService;
use App\Services\Groups\ActivitySlotAttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    Queue::fake();
    $this->freezeSecond();
    $this->host = User::factory()->create(['created_at' => now()->subDays(31)]);
    $this->hostCharacter = Character::factory()->for($this->host)->create(['claimed_at' => now()->subDay()]);
    $this->group = Group::factory()->create(['owner_id' => $this->host->id]);
    $this->character = Character::factory()->unverified()->create();
    $this->attendance = app(ActivitySlotAttendanceService::class);
    $this->complete = fn ($run) => app(ActivityCompletionService::class)->complete($run, [], $this->host->id);
    $this->slot = function (?Character $character = null, array $attributes = []) {
        $run = Activity::factory()->create(['group_id' => $this->group->id, 'status' => Activity::STATUS_ONGOING]);
        $slot = $run->slots()->firstOrFail();
        $slot->update([...$attributes, 'assigned_character_id' => ($character ?? $this->character)->id]);

        return $slot->fresh();
    };
    $this->badge = fn ($slot) => app(ParticipationVerification::class)
        ->badges($this->character->user_id, collect([$slot->activity_id]))->get($slot->activity_id);
});

it('credits distinct spaced attendances and finalizes or reverses verification through ordinary attendance corrections', function () {
    $first = ($this->slot)();
    $this->attendance->checkInSlot($first, $this->host->id);
    expect(($this->badge)($first))->toBeNull();
    ($this->complete)($first->activity);
    $this->travel(23)->hours();
    $tooClose = ($this->slot)();
    $this->attendance->checkInSlot($tooClose, $this->host->id);
    ($this->complete)($tooClose->activity);
    $this->travel(1)->hour();
    $second = ($this->slot)();
    $this->attendance->markLateSlot($second, $this->host->id);
    ($this->complete)($second->activity);
    $this->travel(3)->days();
    $tooEarly = ($this->slot)();
    $this->attendance->checkInSlot($tooEarly, $this->host->id);
    ($this->complete)($tooEarly->activity);
    expect(($this->badge)($first))->toBe('valid')->and(($this->badge)($tooClose))->toBe('invalid')
        ->and(($this->badge)($tooEarly))->toBe('invalid')->and($this->character->fresh()->qualifying_run_count)->toBe(2);

    $this->travel(3)->days();
    $third = ($this->slot)();
    ($this->complete)($third->activity);
    $this->travel(2)->hours();
    $this->actingAs($this->host);
    $correct = function (string $action) use ($third) {
        $this->postJson(route('groups.dashboard.activities.slot-checkins.'.$action, [$this->group, $third->activity_id, $third]),
            ['expected_slot_state_token' => activity_slot_state_token($third->fresh())])->assertOk();
    };
    $correct('store');
    expect(($this->badge)($third))->toBe('pending')->and($this->character->fresh()->qualifying_run_count)->toBe(3);
    $overview = route('groups.activities.overview', [$this->group, $third->activity_id]);
    $this->actingAs($this->character->user)->get($overview)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('activity.verification_status', 'pending'));
    $calendar = $this->getJson(route('account.runs.index', ['start' => $third->activity->starts_at->toDateString()]))
        ->assertOk()->json('activities');
    expect(collect($calendar)->firstWhere('id', $third->activity_id)['verification_status'])->toBe('pending');
    $this->actingAs($this->host)->get($overview)->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('activity.verification_status', null));
    $this->travel(23)->hours();
    $this->artisan('characters:finalize-participation')->assertSuccessful();
    expect($this->character->fresh()->verified_at)->toBeNull();
    $correct('undo');
    expect(($this->badge)($third))->toBe('invalid')->and($this->character->fresh()->qualifying_run_count)->toBe(2);
    $correct('store');
    $this->travel(24)->hours();
    $this->artisan('characters:finalize-participation')->assertSuccessful();
    expect(($this->badge)($third))->toBe('valid')->and($this->character->fresh()->verified_at)->not->toBeNull();
    $correct('undo');
    expect($this->character->fresh()->verified_at)->toBeNull();
    $this->character->update(['verified_at' => now(), 'claimed_at' => now()]);
    $correct('store');
    $correct('undo');
    expect($this->character->fresh()->isClaimed())->toBeTrue()->and($this->character->fresh()->isVerified())->toBeTrue();
});

it('protects guest and ownership boundaries and does not backfill historical confirmations', function () {
    $guest = Character::factory()->provisional()->create();
    $slot = ($this->slot)($guest);
    $this->attendance->checkInSlot($slot, $this->host->id);
    $guest->update(['user_id' => $this->character->user_id]);
    ($this->complete)($slot->activity);
    expect(($this->badge)($slot))->toBeNull();

    $old = ($this->slot)();
    $old->activity->update(['status' => Activity::STATUS_COMPLETE, 'completed_at' => now()->subMonth()]);
    $this->attendance->checkInSlot($old->fresh(), $this->host->id);
    expect(($this->badge)($old))->toBeNull();

    $earned = ($this->slot)();
    $this->attendance->checkInSlot($earned, $this->host->id);
    ($this->complete)($earned->activity);
    $oldOwnerId = $this->character->user_id;
    $this->character->refresh()->update(['user_id' => User::factory()->create()->id]);
    expect($this->character->fresh()->qualifying_run_count)->toBe(0)->and(($this->badge)($earned))->toBeNull()
        ->and(CharacterRunVerification::where('activity_id', $earned->activity_id)->value('user_id'))->toBe($oldOwnerId);
});

it('requires independent confirmed attendance and counts at most one character per account on a run', function () {
    $main = ($this->slot)();
    $run = $main->activity;
    $alt = Character::factory()->unverified()->create(['user_id' => $this->character->user_id]);
    $otherSlot = $run->slots()->whereKeyNot($main->id)->firstOrFail();
    $otherSlot->update(['assigned_character_id' => $alt->id, 'slot_kind' => ActivitySlot::SLOT_KIND_FILL_IN]);
    $this->attendance->checkInSlot($main, $this->host->id);
    $this->attendance->checkInSlot($otherSlot->fresh(), $this->host->id);
    ($this->complete)($run);
    expect($this->character->fresh()->qualifying_run_count + $alt->fresh()->qualifying_run_count)->toBe(1);

    $bench = ($this->slot)(attributes: ['slot_kind' => ActivitySlot::SLOT_KIND_BENCH]);
    $self = ($this->slot)();
    $young = ($this->slot)();
    $hostSlot = ($this->slot)(attributes: ['is_host' => true]);
    $this->attendance->checkInSlot($bench, $this->host->id);
    $this->attendance->checkInSlot($self, $this->character->user_id);
    $this->attendance->checkInSlot($young, User::factory()->create()->id);
    $this->attendance->checkInSlot($hostSlot, $this->host->id);
    foreach ([$bench, $self, $young, $hostSlot] as $excluded) {
        ($this->complete)($excluded->activity);
        expect(CharacterRunVerification::where('activity_id', $excluded->activity_id)->sole()->attended_at)->toBeNull();
    }
});
