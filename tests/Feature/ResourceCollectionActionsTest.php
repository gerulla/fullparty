<?php

use App\Models\Group;
use App\Models\GroupResourceCollection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->group = Group::factory()->create();
    $this->group->features()->update(['resource_hub_enabled' => true]);
    $this->actingAs($this->group->owner);
    $this->folder = fn (string $name, ?int $parent = null, int $order = 0) => GroupResourceCollection::create([
        'group_id' => $this->group->id, 'name' => $name, 'slug' => strtolower($name), 'parent_id' => $parent, 'sort_order' => $order,
    ]);
    $this->endpoint = fn (string $action, ?GroupResourceCollection $collection = null) => route('groups.dashboard.resources.collections.'.$action, [
        'group' => $this->group, ...($collection ? ['collection' => $collection] : []),
    ]);
});

it('renames only the name without detaching nested collections or changing public slugs', function () {
    $root = ($this->folder)('Root');
    $child = ($this->folder)('Child', $root->id, 5);
    $child->update(['is_featured' => true]);
    $this->putJson(($this->endpoint)('update', $child), ['name' => 'Renamed child'])->assertOk()
        ->assertJsonPath('data.name', 'Renamed child')->assertJsonPath('data.parent_id', $root->id)
        ->assertJsonPath('data.slug', 'child')->assertJsonPath('data.sort_order', 5)->assertJsonPath('data.is_featured', true);
    $this->putJson(($this->endpoint)('update', $child), ['name' => 'Bad/name'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $this->postJson(($this->endpoint)('store'), ['name' => 'Bad/name', 'slug' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors('name');
    expect($child->fresh()->name)->toBe('Renamed child');
    $this->assertDatabaseHas('audit_logs', ['action' => 'group.resources.collection_saved', 'subject_id' => $child->id]);
});

it('moves only siblings even when their old order values are tied and retains order after reload', function () {
    $parent = ($this->folder)('Parent');
    $first = ($this->folder)('First', $parent->id);
    $second = ($this->folder)('Second', $parent->id);
    $third = ($this->folder)('Third', $parent->id);
    $child = ($this->folder)('Child', $second->id, 12);
    $response = $this->postJson(($this->endpoint)('reorder', $second), ['offset' => -1])->assertOk();
    expect(array_column($response->json('data'), 'id'))->toBe([$second->id, $first->id, $third->id]);
    expect($second->fresh()->sort_order)->toBe(0)->and($first->fresh()->sort_order)->toBe(1)
        ->and($child->fresh()->sort_order)->toBe(12)->and($child->fresh()->parent_id)->toBe($second->id);
    $this->postJson(($this->endpoint)('reorder', $second), ['offset' => -1])->assertOk();
    $this->postJson(($this->endpoint)('reorder', $second), ['offset' => 1])->assertOk();
    expect($first->fresh()->sort_order)->toBe(0)->and($second->fresh()->sort_order)->toBe(1);
    $this->get(route('groups.dashboard.resources.manage', $this->group))->assertInertia(fn (Assert $page) => $page
        ->where('collections', fn ($items) => collect($items)->where('parent_id', $parent->id)->pluck('id')->all() === [$first->id, $second->id, $third->id]));
});

it('rejects invalid reorder directions and operations against another group', function () {
    $folder = ($this->folder)('Folder');
    $otherGroup = Group::factory()->create();
    $other = GroupResourceCollection::create(['group_id' => $otherGroup->id, 'name' => 'Private', 'slug' => 'private']);
    $this->postJson(($this->endpoint)('reorder', $folder), ['offset' => 2])->assertUnprocessable();
    $this->postJson(($this->endpoint)('reorder', $other), ['offset' => 1])->assertNotFound();
    $this->putJson(($this->endpoint)('update', $other), ['name' => 'Renamed'])->assertNotFound();
    $this->deleteJson(($this->endpoint)('destroy', $other))->assertNotFound();
    expect($other->fresh()->name)->toBe('Private');
});

it('denies collection changes by members and banned moderators', function () {
    $member = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $member->id, 'role' => 'member']);
    $folder = ($this->folder)('Folder');
    $this->actingAs($member)->putJson(($this->endpoint)('update', $folder), ['name' => 'Renamed'])->assertForbidden();
    $this->postJson(($this->endpoint)('store'), ['name' => 'New', 'slug' => 'new'])->assertForbidden();

    $moderator = User::factory()->create();
    $this->group->memberships()->create(['user_id' => $moderator->id, 'role' => 'moderator']);
    $this->group->bans()->create(['user_id' => $moderator->id, 'banned_by' => $this->group->owner_id]);
    $this->actingAs($moderator)->postJson(($this->endpoint)('reorder', $folder), ['offset' => 1])->assertForbidden();
    $this->deleteJson(($this->endpoint)('destroy', $folder))->assertForbidden();
});
