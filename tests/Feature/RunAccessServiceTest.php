<?php

use App\Models\Activity;
use App\Models\Group;
use App\Models\User;
use App\Services\Runs\RunAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('keeps individual and query permissions equivalent for public, private and draft runs', function (string $role, bool $public, bool $private, bool $draft) {
    $owner = User::factory()->create();
    $viewer = match ($role) {
        'guest' => null,
        'owner' => $owner,
        default => User::factory()->create(),
    };
    $group = Group::factory()->create([
        'owner_id' => $owner->id,
        'join_mode' => Group::JOIN_MODE_INVITE_ONLY,
        'is_visible' => false,
    ]);
    if (in_array($role, ['member', 'admin', 'moderator'], true)) {
        $group->memberships()->create([
            'user_id' => $viewer->id,
            'role' => $role,
            'joined_at' => now(),
        ]);
    }
    $activity = Activity::factory()->create([
        'group_id' => $group->id,
        'organized_by_user_id' => $role === 'organizer' ? $viewer->id : $owner->id,
    ]);
    $access = app(RunAccessService::class);

    $viewerId = $viewer?->id;
    foreach ([
        [Activity::STATUS_SCHEDULED, true, $public],
        [Activity::STATUS_SCHEDULED, false, $private],
        [Activity::STATUS_DRAFT, true, $draft],
    ] as [$status, $isPublic, $visible]) {
        $activity->update(['status' => $status, 'is_public' => $isPublic, 'allow_guest_applications' => $isPublic]);
        expect($access->canView($group, $activity, $viewerId))->toBe($visible)
            ->and($access->scopeVisibleTo(Activity::query(), $viewerId)->exists())->toBe($visible)
            ->and($access->scopeVisibleTo(Activity::query(), $viewerId, includeDrafts: false)->exists())->toBe($visible && $status !== Activity::STATUS_DRAFT)
            ->and($access->canApply($group, $activity, $viewerId))->toBe($visible);
    }

    if (in_array($role, ['member', 'owner', 'organizer'], true)) {
        $group->bans()->create(['user_id' => $viewerId, 'banned_by_user_id' => $owner->id]);
        $activity->update(['status' => Activity::STATUS_SCHEDULED]);
        expect($access->canView($group->fresh(), $activity, $viewerId))->toBeFalse()
            ->and($access->scopeVisibleTo(Activity::query(), $viewerId)->exists())->toBeFalse();
    }
})->with([
    ['guest', true, false, false],
    ['outsider', true, false, false],
    ['owner', true, true, true],
    ['admin', true, true, true],
    ['moderator', true, true, true],
    ['member', true, true, false],
    ['organizer', true, true, true],
]);

it('does not grant access through a mismatched group or leak query branches past existing constraints', function () {
    $viewer = User::factory()->create();
    $ownGroup = Group::factory()->create(['owner_id' => $viewer->id]);
    $otherGroup = Group::factory()->create();
    $ownDraft = Activity::factory()->create(['group_id' => $ownGroup->id, 'status' => Activity::STATUS_DRAFT]);
    $otherRun = Activity::factory()->create(['group_id' => $otherGroup->id, 'status' => Activity::STATUS_SCHEDULED, 'is_public' => true]);
    $access = app(RunAccessService::class);

    expect($access->canView($ownGroup, $otherRun, $viewer->id))->toBeFalse()
        ->and($access->canParticipate($ownGroup, $otherRun, $viewer->id))->toBeFalse()
        ->and($access->scopeVisibleTo(Activity::where('group_id', $otherGroup->id), $viewer->id)->pluck('id')->all())->toBe([$otherRun->id])
        ->and($ownGroup->activities()->tap(fn ($query) => $access->scopeVisibleTo($query, $viewer->id))->pluck('id')->all())->toBe([$ownDraft->id]);
});
