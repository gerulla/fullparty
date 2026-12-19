<?php

use App\Models\Activity;
use App\Models\Group;
use App\Models\GroupUserNote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('remembers the selected report target through login without exposing content to guests', function () {
    $group = Group::factory()->create(['is_visible' => true]);
    $url = route('reports.create', ['type' => 'group', 'id' => $group->id]);
    $this->get($url)->assertRedirect(route('login'))->assertSessionHas('url.intended', $url);
    $this->actingAs(User::factory()->create())->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Reports/Create')->where('target.type', 'group')->where('target.id', $group->id)->where('target.label', $group->name));
    $group->update(['is_visible' => false]);
    $this->get($url)->assertNotFound();
    $this->assertDatabaseCount('content_reports', 0);
});

it('allows reporting shared notes only from an existing authorized review context', function () {
    $subject = User::factory()->create();
    $viewer = User::factory()->create();
    $source = Group::factory()->create();
    $reviewGroup = Group::factory()->create(['owner_id' => $viewer->id]);
    $note = GroupUserNote::create(['group_id' => $source->id, 'user_id' => $subject->id,
        'author_user_id' => $source->owner_id, 'body' => 'Shared moderation note', 'severity' => 'info', 'is_shared_with_groups' => true]);
    $url = route('reports.create', ['type' => 'member_note', 'id' => $note->id]);
    $this->actingAs($viewer)->get($url)->assertNotFound();
    config(['group_notes.sharing_enabled' => true]);
    $activity = Activity::factory()->create(['group_id' => $reviewGroup->id]);
    $activity->applications()->create(['user_id' => $subject->id, 'status' => 'pending']);
    $this->get($url)->assertOk();
    config(['group_notes.sharing_enabled' => false]);
    $reviewGroup->memberships()->create(['user_id' => $subject->id, 'role' => 'member', 'joined_at' => now()]);
    $this->get($url)->assertNotFound();
    config(['group_notes.sharing_enabled' => true]);
    $this->get($url)->assertOk();
    $note->update(['is_shared_with_groups' => false]);
    $this->get($url)->assertNotFound();
    $note->update(['is_shared_with_groups' => true]);
    $this->actingAs($subject)->get($url)->assertNotFound();
    $this->actingAs(User::factory()->create())->get($url)->assertNotFound();
});
