<?php

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\ActivityTypeVersion;
use App\Models\Group;
use App\Models\User;
use App\Services\Dashboard\V2HomeDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo(now()->startOfSecond());
    $this->user = User::factory()->create();
    $this->group = Group::factory()->create(['is_visible' => true]);
    $this->version = ActivityTypeVersion::factory()->create([
        'layout_schema' => [],
        'prog_points' => [['key' => 'start', 'label' => ['en' => 'From Start', 'de' => 'Von Anfang an']]],
    ]);
    $this->run = Activity::factory()->create([
        'group_id' => $this->group->id,
        'activity_type_version_id' => $this->version->id,
        'status' => Activity::STATUS_SCHEDULED,
        'starts_at' => now()->addDay(),
        'is_public' => true,
        'needs_application' => true,
        'allow_guest_applications' => true,
        'target_prog_point_key' => 'start',
        'organized_by_user_id' => $this->user->id,
    ]);
    $this->group->memberships()->where('user_id', $this->user->id)->delete();
});

it('only links a home run cards group when the viewer can access its dashboard', function (bool $visible, string $joinMode, bool $allowed) {
    app()->setLocale('de');
    $this->group->update(['is_visible' => $visible, 'join_mode' => $joinMode]);
    $href = route('groups.dashboard', ['locale' => 'de', 'group' => $this->group->slug], false);
    $card = app(V2HomeDataService::class)->hostedRuns($this->user)[0];

    expect($card['group']['dashboard_href'])->toBe($allowed ? $href : null);
    $this->actingAs($this->user)->get($href)->assertStatus($allowed ? 200 : 404);
})->with([
    'public open group' => [true, Group::JOIN_MODE_OPEN, true],
    'visible invite-only group' => [true, Group::JOIN_MODE_INVITE_ONLY, false],
    'hidden open group' => [false, Group::JOIN_MODE_OPEN, false],
]);

it('offers a new application only after withdrawal and ignores other applicants', function () {
    ActivityApplication::factory()->create(['activity_id' => $this->run->id]);
    $cards = app(V2HomeDataService::class);
    $run = $cards->hostedRuns($this->user)[0];
    expect($run['has_existing_application'])->toBeFalse()
        ->and($run['can_apply'])->toBeTrue()
        ->and($run)->not->toHaveKey('secret_key');

    $application = ActivityApplication::factory()->create([
        'activity_id' => $this->run->id, 'user_id' => $this->user->id, 'status' => ActivityApplication::STATUS_ASSIGNED,
    ]);
    $run = $cards->hostedRuns($this->user)[0];
    expect($run['has_existing_application'])->toBeTrue()
        ->and($run['can_apply'])->toBeFalse()
        ->and($run['participation_status'])->toBe('pending');

    $application->update(['status' => ActivityApplication::STATUS_WITHDRAWN]);
    $run = $cards->hostedRuns($this->user)[0];
    expect($run['has_existing_application'])->toBeFalse()
        ->and($run['can_apply'])->toBeTrue()
        ->and($run['participation_status'])->toBe('withdrawn');
});

it('omits the apply action for runs that do not use applications or have reached their start', function (array $attributes) {
    $this->run->update($attributes);
    $run = app(V2HomeDataService::class)->hostedRuns($this->user)[0];

    expect($run['can_apply'])->toBeFalse()->and($run['application_href'])->toBeNull();
})->with([
    'no application form' => fn () => ['needs_application' => false],
    'starts now' => fn () => ['starts_at' => now()],
]);
