<?php

use App\Models\Activity;
use App\Models\ActivityApplication;
use App\Models\Character;
use App\Models\Group;
use App\Models\GroupMembership;
use App\Models\GroupUserNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->owner = User::factory()->create();
    Character::factory()->primary()->create(['user_id' => $this->owner->id]);
    $this->group = Group::factory()->open()->create(['owner_id' => $this->owner->id]);
    $this->activity = Activity::factory()->create(['group_id' => $this->group->id]);
    $this->applicant = User::factory()->create();
    $this->application = ActivityApplication::factory()->create([
        'activity_id' => $this->activity->id,
        'user_id' => $this->applicant->id,
    ]);
    $this->notesUrl = route('groups.dashboard.activities.applicant-queue.application-notes', [
        'group' => $this->group->slug,
        'activity' => $this->activity->id,
        'application' => $this->application->id,
    ]);
});

it('shows only the reviewing group’s notes and addenda for a nonmember applicant while sharing is disabled', function () {
    $this->group->memberships()->where('user_id', $this->applicant->id)->delete();
    $note = GroupUserNote::create([
        'group_id' => $this->group->id, 'user_id' => $this->applicant->id,
        'author_user_id' => $this->owner->id, 'severity' => 'warning',
        'body' => 'Group context', 'is_shared_with_groups' => false,
    ]);
    $note->addenda()->create(['author_user_id' => $this->owner->id, 'body' => 'Follow-up context']);
    $otherGroup = Group::factory()->create();
    foreach ([true, false] as $shared) {
        GroupUserNote::create([
            'group_id' => $otherGroup->id, 'user_id' => $this->applicant->id,
            'author_user_id' => $this->owner->id, 'severity' => 'info',
            'body' => $shared ? 'Shared context' : 'Private context', 'is_shared_with_groups' => $shared,
        ]);
    }
    $this->actingAs($this->owner)->getJson($this->notesUrl)->assertOk()
        ->assertJsonPath('notes.can_view', true)
        ->assertJsonCount(1, 'notes.current_group')
        ->assertJsonPath('notes.current_group.0.addenda.0.body', 'Follow-up context')
        ->assertJsonCount(0, 'notes.shared')
        ->assertJsonMissing(['body' => 'Shared context'])
        ->assertJsonMissing(['body' => 'Private context']);

    $moderator = User::factory()->create();
    Character::factory()->primary()->create(['user_id' => $moderator->id]);
    $this->group->memberships()->create(['user_id' => $moderator->id, 'role' => GroupMembership::ROLE_MODERATOR, 'joined_at' => now()]);
    $this->actingAs($moderator)->getJson($this->notesUrl)->assertOk()->assertJsonPath('notes.can_view', true);

    $member = User::factory()->create();
    Character::factory()->primary()->create(['user_id' => $member->id]);
    $this->group->memberships()->create(['user_id' => $member->id, 'role' => GroupMembership::ROLE_MEMBER, 'joined_at' => now()]);
    $this->actingAs($member)->getJson($this->notesUrl)->assertForbidden();
});

it('hides notes when reviewing yourself or a guest', function () {
    $this->application->update(['user_id' => $this->owner->id]);
    $this->actingAs($this->owner)->getJson($this->notesUrl)->assertOk()
        ->assertJsonPath('notes.can_view', false)->assertJsonCount(0, 'notes.current_group')->assertJsonCount(0, 'notes.shared');
    $this->application->update(['user_id' => null]);
    $this->actingAs($this->owner)->getJson($this->notesUrl)->assertOk()->assertJsonPath('notes.can_view', false);
});

it('rejects mismatched applications, activities and groups', function () {
    $this->application->update(['activity_id' => Activity::factory()->create(['group_id' => $this->group->id])->id]);
    $this->actingAs($this->owner)->getJson($this->notesUrl)->assertNotFound();

    $this->application->update(['activity_id' => $this->activity->id]);
    $this->activity->update(['group_id' => Group::factory()->create()->id]);
    $this->actingAs($this->owner)->getJson($this->notesUrl)->assertNotFound();
});
