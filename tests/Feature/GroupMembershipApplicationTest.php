<?php

use App\Models\AuditLog;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\GroupMembershipApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

function membershipApplicationSettingsPayload(Group $group, string $joinMode): array
{
    return [
        'name' => $group->name,
        'description' => $group->description,
        'profile_picture' => null,
        'banner_image' => null,
        'discord_invite_url' => $group->discord_invite_url,
        'datacenter' => $group->datacenter,
        'join_mode' => $joinMode,
        'is_visible' => $group->is_visible,
    ];
}

it('rejects the retired mode and creates a permanent invite when a static group opens', function () {
    $group = Group::factory()->create(['group_type' => Group::TYPE_STATIC]);

    $this->actingAs($group->owner)
        ->put(route('groups.dashboard.settings.update', $group), membershipApplicationSettingsPayload($group, Group::JOIN_MODE_APPLICATION))
        ->assertSessionHasErrors('join_mode');

    expect($group->fresh()->join_mode)->toBe(Group::JOIN_MODE_INVITE_ONLY)
        ->and($group->fresh()->membership_application_schema)->toBeNull();

    $this->put(route('groups.dashboard.settings.update', $group), membershipApplicationSettingsPayload($group, Group::JOIN_MODE_OPEN))
        ->assertSessionDoesntHaveErrors();
    expect($group->fresh()->join_mode)->toBe(Group::JOIN_MODE_OPEN)
        ->and($group->fresh()->hasPermanentInvite())->toBeTrue();
});

it('keeps retired request and review endpoints closed even for legacy groups', function () {
    Queue::fake();
    $group = Group::factory()->applicationBased()->create();
    $request = GroupMembershipApplication::factory()->create(['group_id' => $group->id]);
    $this->actingAs($group->owner)
        ->post(route('groups.membership-applications.store', $group), ['answers' => ['intro' => 'No']])
        ->assertNotFound();
    $this->post(route('groups.dashboard.membership-applications.approve', [$group, $request]))
        ->assertNotFound();

    expect($request->fresh()->status)->toBe(GroupMembershipApplication::STATUS_PENDING)
        ->and(GroupMembershipApplication::count())->toBe(1)
        ->and($group->memberships()->where('user_id', $request->user_id)->exists())->toBeFalse();
    Queue::assertNothingPushed();
});

it('cancels every pending membership request and preserves membership and historical evidence', function () {
    Queue::fake();
    $legacy = Group::factory()->applicationBased()->create([
        'membership_application_schema' => [['id' => 'intro', 'type' => 'small_text']],
        'is_visible' => false,
    ]);
    $open = Group::factory()->open()->create();
    $inviteOnly = Group::factory()->inviteOnly()->create();
    $pending = collect([$legacy, $open, $inviteOnly])->map(fn (Group $group) => GroupMembershipApplication::factory()->create(['group_id' => $group->id]));
    $approved = GroupMembershipApplication::factory()->approved()->create(['group_id' => $legacy->id]);
    $declined = GroupMembershipApplication::factory()->declined()->create(['group_id' => $legacy->id]);
    $approvedBefore = $approved->fresh()->getAttributes();
    $declinedBefore = $declined->fresh()->getAttributes();
    $answers = $pending->mapWithKeys(fn ($request) => [$request->id => [$request->answers, $request->form_snapshot]]);
    $memberships = GroupMembership::count();
    $invites = DB::table('group_invites')->count();
    $schema = $legacy->membership_application_schema;

    $migration = require database_path('migrations/2026_10_21_200000_retire_group_membership_requests.php');
    $migration->up();

    expect($legacy->fresh()->join_mode)->toBe(Group::JOIN_MODE_INVITE_ONLY)
        ->and($legacy->fresh()->is_visible)->toBeFalse()
        ->and($legacy->fresh()->membership_application_schema)->toBe($schema)
        ->and($open->fresh()->join_mode)->toBe(Group::JOIN_MODE_OPEN)
        ->and($inviteOnly->fresh()->join_mode)->toBe(Group::JOIN_MODE_INVITE_ONLY)
        ->and(GroupMembership::count())->toBe($memberships)
        ->and(DB::table('group_invites')->count())->toBe($invites)
        ->and($approved->fresh()->getAttributes())->toBe($approvedBefore)
        ->and($declined->fresh()->getAttributes())->toBe($declinedBefore)
        ->and(GroupMembershipApplication::where('status', 'pending')->count())->toBe(0);

    foreach ($pending as $request) {
        $request->refresh();
        expect($request->status)->toBe(GroupMembershipApplication::STATUS_CANCELLED)
            ->and($request->cancelled_at)->not->toBeNull()
            ->and($request->cancellation_reason)->toBe('membership_requests_retired')
            ->and($request->reviewed_at)->toBeNull()
            ->and($request->reviewed_by_user_id)->toBeNull()
            ->and([$request->answers, $request->form_snapshot])->toBe($answers[$request->id]);
    }

    $logs = AuditLog::where('action', 'group.membership_requests.retired')->get();
    expect($logs)->toHaveCount(3);
    $legacyLog = $logs->firstWhere('scope_id', $legacy->id);
    expect($legacyLog->actor_user_id)->toBeNull()
        ->and($legacyLog->metadata['previous_join_mode'])->toBe('application')
        ->and($legacyLog->metadata['join_mode'])->toBe('invite_only')
        ->and($legacyLog->metadata['cancelled_request_count'])->toBe(1);

    // Retrying or rolling back must not reopen requests or duplicate the audit events.
    $migration->down();
    $migration->up();
    expect(GroupMembershipApplication::where('status', 'cancelled')->count())->toBe(3)
        ->and(AuditLog::where('action', 'group.membership_requests.retired')->count())->toBe(3);
    Queue::assertNothingPushed();
});
